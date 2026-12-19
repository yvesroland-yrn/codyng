<?php

namespace App\Ai\Tools;

use App\Enums\ReminderType;
use App\Models\Prospect;
use App\Models\User;
use App\Services\ReminderService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ScheduleReminderTool extends AgentTool
{
    public function __construct(private readonly ReminderService $reminders) {}

    public function name(): string
    {
        return 'schedule_reminder';
    }

    public function description(): string
    {
        return 'Propose de programmer une relance ou un rendez-vous pour un prospect (date et heure futures, fuseau Africa/Abidjan). Refusé si le prospect ne veut plus être contacté. Nécessite la confirmation de l\'utilisateur.';
    }

    public function requiresConfirmation(): bool
    {
        return true;
    }

    public function permission(): string
    {
        return 'prospects.manage';
    }

    public function parameters(): array
    {
        return ['properties' => [
            'prospect_id' => ['type' => 'integer'],
            'due_at' => ['type' => 'string', 'description' => 'AAAA-MM-JJ HH:MM'],
            'type' => ['type' => 'string', 'enum' => ReminderType::values()],
            'note' => ['type' => 'string'],
        ], 'required' => ['prospect_id', 'due_at']];
    }

    public function rules(): array
    {
        return [
            'prospect_id' => ['required', 'integer'],
            'due_at' => ['required', 'date', 'after:now'],
            'type' => ['nullable', Rule::in(ReminderType::values())],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function precheck(User $user, array $input): ?string
    {
        $p = Prospect::ownedBy($user)->find($input['prospect_id']);

        return match (true) {
            ! $p => 'Prospect introuvable parmi vos prospects.',
            ! $p->isContactable() => 'Ce prospect a demandé à ne plus être contacté : aucune relance possible.',
            default => null,
        };
    }

    public function summarize(User $user, array $input): string
    {
        $p = Prospect::find($input['prospect_id']);
        $type = ReminderType::tryFrom($input['type'] ?? 'follow_up')?->label() ?? 'Relance';

        return "{$type} de ".($p?->full_name ?? 'ce prospect').' le '
            .Carbon::parse($input['due_at'])->locale('fr')->isoFormat('dddd D MMMM [à] HH[h]mm')
            .(! empty($input['note']) ? " — {$input['note']}" : '');
    }

    public function execute(User $user, array $input): array
    {
        $p = Prospect::ownedBy($user)->findOrFail($input['prospect_id']);
        $r = $this->reminders->schedule($p, $user, $input, 'ai');

        return ['reminder_id' => $r->id, 'message' => "Relance programmée pour {$p->full_name}."];
    }
}
