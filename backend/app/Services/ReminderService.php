<?php

namespace App\Services;

use App\Enums\InteractionType;
use App\Enums\ProspectStage;
use App\Enums\ReminderStatus;
use App\Models\Prospect;
use App\Models\ProspectReminder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Relances commerciales : création, réalisation, suggestions.
 * Règle absolue : aucune relance pour un prospect qui a refusé d'être contacté.
 */
class ReminderService
{
    /** Délai (jours) sans contact après lequel une relance est suggérée, par étape. */
    public const SUGGESTION_DELAYS = [
        'first_contact' => 3,
        'interested' => 2,
        'presentation' => 3,
        'negotiation' => 2,
        'won' => 30,   // suivi après achat
        'loyal' => 45, // fidélisation
    ];

    public function schedule(Prospect $prospect, User $actor, array $data, string $origin = 'manual'): ProspectReminder
    {
        $this->assertContactable($prospect);

        $reminder = $prospect->reminders()->create([
            'user_id' => $prospect->user_id,
            'due_at' => Carbon::parse($data['due_at']),
            'type' => $data['type'] ?? 'follow_up',
            'note' => $data['note'] ?? null,
            'origin' => $origin,
        ]);
        $this->syncNextFollowUp($prospect);

        return $reminder;
    }

    public function reschedule(ProspectReminder $reminder, array $data): ProspectReminder
    {
        $reminder->loadMissing('prospect');
        if (isset($data['due_at'])) {
            $this->assertContactable($reminder->prospect);
        }
        $reminder->fill($data);
        if ($reminder->isDirty('due_at')) {
            $reminder->notified_at = null;
        }
        $reminder->save();
        $this->syncNextFollowUp($reminder->prospect);

        return $reminder;
    }

    /**
     * Marque la relance comme faite, enregistre l'interaction et programme
     * éventuellement la suivante.
     */
    public function complete(ProspectReminder $reminder, User $actor, array $data = []): ProspectReminder
    {
        $reminder->loadMissing('prospect');
        $reminder->update(['status' => ReminderStatus::Done, 'completed_at' => now()]);

        $prospect = $reminder->prospect;
        $prospect->interactions()->create([
            'user_id' => $actor->id,
            'type' => $data['interaction_type'] ?? InteractionType::Call->value,
            'summary' => $data['summary'] ?? 'Relance effectuée'.($reminder->note ? ' : '.$reminder->note : ''),
            'outcome' => $data['outcome'] ?? null,
            'occurred_at' => now(),
        ]);
        $prospect->forceFill(['last_contacted_at' => now()])->save();

        if (! empty($data['next_due_at']) && $prospect->isContactable()) {
            $this->schedule($prospect, $actor, ['due_at' => $data['next_due_at'], 'note' => $data['next_note'] ?? null]);
        } else {
            $this->syncNextFollowUp($prospect);
        }

        return $reminder->refresh();
    }

    public function cancel(ProspectReminder $reminder): ProspectReminder
    {
        $reminder->loadMissing('prospect');
        $reminder->update(['status' => ReminderStatus::Cancelled]);
        $this->syncNextFollowUp($reminder->prospect);

        return $reminder;
    }

    /** next_follow_up_at = échéance de la prochaine relance en attente. */
    public function syncNextFollowUp(Prospect $prospect): void
    {
        $next = $prospect->reminders()->where('status', ReminderStatus::Pending->value)->min('due_at');
        $prospect->forceFill(['next_follow_up_at' => $next])->save();
    }

    /**
     * Prospects qui mériteraient une relance : contactables, sans relance en
     * attente, et sans contact depuis le délai prévu pour leur étape.
     * Chaque suggestion indique la raison, fondée uniquement sur les données.
     *
     * @return Collection<int, array{prospect: Prospect, reason: string, days_since_contact: int|null}>
     */
    public function suggestions(User $user, int $limit = 20): Collection
    {
        $prospects = Prospect::visibleTo($user)
            ->ownedBy($user)
            ->contactable()
            ->whereIn('stage', array_keys(self::SUGGESTION_DELAYS))
            ->whereDoesntHave('reminders', fn ($q) => $q->where('status', ReminderStatus::Pending->value))
            ->orderBy('last_contacted_at')
            ->limit(200)
            ->get();

        return $prospects->map(function (Prospect $p) {
            $delay = self::SUGGESTION_DELAYS[$p->stage->value];
            $days = $p->last_contacted_at ? (int) $p->last_contacted_at->diffInDays(now()) : null;
            if ($days !== null && $days < $delay) {
                return null;
            }

            $reason = match (true) {
                $days === null => "Étape « {$p->stage->label()} » mais aucun contact enregistré.",
                $p->stage === ProspectStage::Presentation => "Présentation du produit il y a {$days} jours sans réponse enregistrée : une relance courtoise est recommandée.",
                $p->stage === ProspectStage::Won => "Achat il y a {$days} jours : prenez des nouvelles et vérifiez sa satisfaction.",
                $p->stage === ProspectStage::Loyal => "Dernier contact il y a {$days} jours : un message de fidélisation est conseillé.",
                default => "Étape « {$p->stage->label()} », dernier contact il y a {$days} jours.",
            };

            return ['prospect' => $p, 'reason' => $reason, 'days_since_contact' => $days];
        })->filter()->take($limit)->values();
    }

    private function assertContactable(Prospect $prospect): void
    {
        if (! $prospect->isContactable()) {
            throw ValidationException::withMessages([
                'prospect' => 'Ce prospect a refusé d\'être contacté ou est perdu : aucune relance possible.',
            ]);
        }
    }
}
