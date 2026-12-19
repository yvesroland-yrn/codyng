<?php

namespace App\Services;

use App\Enums\ConsentStatus;
use App\Enums\InteractionType;
use App\Enums\ProspectStage;
use App\Enums\ReminderStatus;
use App\Exceptions\DuplicateProspectException;
use App\Models\Prospect;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Logique métier des prospects : création sans doublon, changement d'étape
 * avec historique, désinscription qui suspend toutes les relances.
 */
class ProspectService
{
    public function __construct(
        private readonly PhoneNormalizer $phones,
        private readonly DuplicateDetector $duplicates,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @throws DuplicateProspectException si un prospect identique existe déjà
     */
    public function create(User $owner, array $data): Prospect
    {
        $country = $data['country'] ?? 'CI';
        $existing = $this->duplicates->findFor($owner, $data['phone'] ?? null, $data['email'] ?? null, $country);
        if ($existing->isNotEmpty()) {
            throw new DuplicateProspectException($existing);
        }

        return DB::transaction(function () use ($owner, $data, $country) {
            $prospect = new Prospect(Arr::except($data, ['user_id', 'phone_normalized']));
            $prospect->user_id = $owner->id;
            $prospect->country = $country;
            $prospect->phone_normalized = $this->phones->normalize($data['phone'] ?? null, $country);
            $this->applyConsentSideEffects($prospect);
            $prospect->save();

            $this->logger->log('prospect.created', $prospect, ['source_id' => $prospect->prospect_source_id], $owner);

            return $prospect;
        });
    }

    /**
     * @throws DuplicateProspectException
     */
    public function update(Prospect $prospect, array $data, User $actor): Prospect
    {
        $country = $data['country'] ?? $prospect->country;
        if (array_key_exists('phone', $data) || array_key_exists('email', $data)) {
            $owner = $prospect->loadMissing('user')->user;
            $existing = $this->duplicates->findFor(
                $owner,
                $data['phone'] ?? $prospect->phone,
                $data['email'] ?? $prospect->email,
                $country,
                $prospect->id,
            );
            if ($existing->isNotEmpty()) {
                throw new DuplicateProspectException($existing);
            }
        }

        $previousStage = $prospect->stage;

        return DB::transaction(function () use ($prospect, $data, $actor, $country, $previousStage) {
            $prospect->fill(Arr::except($data, ['user_id', 'phone_normalized', 'stage']));
            if (array_key_exists('phone', $data)) {
                $prospect->phone_normalized = $this->phones->normalize($data['phone'], $country);
            }
            $this->applyConsentSideEffects($prospect);
            $prospect->save();

            if (isset($data['stage']) && $data['stage'] !== $previousStage?->value) {
                $this->moveToStage($prospect, ProspectStage::from($data['stage']), $actor);
            }

            return $prospect->refresh();
        });
    }

    /** Déplacement dans le pipeline (utilisé aussi par le Kanban). */
    public function moveToStage(Prospect $prospect, ProspectStage $stage, User $actor, ?string $lostReason = null): Prospect
    {
        $from = $prospect->stage;
        if ($from === $stage) {
            return $prospect;
        }

        $prospect->stage = $stage;
        if ($stage === ProspectStage::Lost) {
            $prospect->lost_reason = $lostReason ?? $prospect->lost_reason;
            $prospect->next_follow_up_at = null;
            $this->suspendReminders($prospect);
        }
        $prospect->save();

        $prospect->interactions()->create([
            'user_id' => $actor->id,
            'type' => InteractionType::StageChange,
            'summary' => sprintf('%s → %s', $from?->label() ?? '—', $stage->label()),
            'occurred_at' => now(),
            'meta' => ['from' => $from?->value, 'to' => $stage->value, 'lost_reason' => $lostReason],
        ]);

        return $prospect;
    }

    /**
     * Le prospect demande à ne plus être contacté : on bloque messages et
     * relances, de façon définitive jusqu'à un nouveau consentement explicite.
     */
    public function optOut(Prospect $prospect, User $actor): Prospect
    {
        $prospect->do_not_contact = true;
        $prospect->consent_status = ConsentStatus::Refused;
        $prospect->opted_out_at = now();
        $prospect->next_follow_up_at = null;
        $prospect->save();
        $this->suspendReminders($prospect);
        $this->logger->log('prospect.opted_out', $prospect, [], $actor);

        return $prospect;
    }

    public function suspendReminders(Prospect $prospect): int
    {
        return $prospect->reminders()
            ->where('status', ReminderStatus::Pending->value)
            ->update(['status' => ReminderStatus::Suspended->value]);
    }

    private function applyConsentSideEffects(Prospect $prospect): void
    {
        if ($prospect->isDirty('consent_status')) {
            $prospect->consent_at = now();
            if ($prospect->consent_status === ConsentStatus::Refused) {
                $prospect->do_not_contact = true;
                $prospect->opted_out_at ??= now();
                $prospect->next_follow_up_at = null;
                if ($prospect->exists) {
                    $this->suspendReminders($prospect);
                }
            }
        }
    }
}
