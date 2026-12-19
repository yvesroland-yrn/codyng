<?php

namespace App\Ai\Tools;

use App\Models\ProspectReminder;
use App\Models\User;
use App\Services\ReminderService;

class GetFollowupsDueTool extends AgentTool
{
    public function __construct(private readonly ReminderService $reminders) {}

    public function name(): string
    {
        return 'get_followups_due';
    }

    public function description(): string
    {
        return "Relances programmées arrivées à échéance (aujourd'hui ou en retard, ou dans les N prochains jours) et prospects qui mériteraient une relance selon le temps écoulé depuis le dernier contact. Exclut automatiquement les prospects qui ont refusé d'être contactés.";
    }

    public function parameters(): array
    {
        return ['properties' => ['days_ahead' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 30]]];
    }

    public function rules(): array
    {
        return ['days_ahead' => ['nullable', 'integer', 'min:0', 'max:30']];
    }

    public function execute(User $user, array $input): array
    {
        $until = now()->addDays($input['days_ahead'] ?? 0)->endOfDay();
        $due = ProspectReminder::with('prospect')->ownedBy($user)->pending()
            ->where('due_at', '<=', $until)->orderBy('due_at')->limit(50)->get()
            ->filter(fn ($r) => $r->prospect?->isContactable());

        return [
            'count' => $due->count(),
            'relances_programmees' => $due->map(fn ($r) => [
                'reminder_id' => $r->id,
                'prospect' => Presenters::prospect($r->prospect),
                'echeance' => $r->due_at->toDateTimeString(),
                'en_retard' => $r->due_at->isPast(),
                'type' => $r->type->label(),
                'note' => $r->note,
            ])->values()->all(),
            'suggestions' => $this->reminders->suggestions($user, 15)->map(fn ($s) => [
                'prospect' => Presenters::prospect($s['prospect']),
                'raison' => $s['reason'],
            ])->all(),
        ];
    }
}
