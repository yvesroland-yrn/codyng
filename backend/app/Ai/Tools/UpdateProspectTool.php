<?php

namespace App\Ai\Tools;

use App\Enums\InterestLevel;
use App\Enums\ProspectStage;
use App\Models\Prospect;
use App\Models\User;
use App\Services\ProspectService;
use Illuminate\Validation\Rule;

class UpdateProspectTool extends AgentTool
{
    public function __construct(private readonly ProspectService $prospects) {}

    public function name(): string
    {
        return 'update_prospect';
    }

    public function description(): string
    {
        return "Propose une mise à jour d'une fiche prospect : étape du pipeline, niveau d'intérêt (avec justification fondée sur les faits enregistrés), besoins, motif de perte. Nécessite la confirmation de l'utilisateur.";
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
            'stage' => ['type' => 'string', 'enum' => ProspectStage::values()],
            'interest_level' => ['type' => 'string', 'enum' => InterestLevel::values()],
            'interest_reason' => ['type' => 'string'],
            'needs' => ['type' => 'string'],
            'lost_reason' => ['type' => 'string'],
        ], 'required' => ['prospect_id']];
    }

    public function rules(): array
    {
        return [
            'prospect_id' => ['required', 'integer'],
            'stage' => ['nullable', Rule::in(ProspectStage::values())],
            'interest_level' => ['nullable', Rule::in(InterestLevel::values())],
            'interest_reason' => ['nullable', 'required_with:interest_level', 'string', 'max:1000'],
            'needs' => ['nullable', 'string', 'max:2000'],
            'lost_reason' => ['nullable', 'required_if:stage,lost', 'string', 'max:255'],
        ];
    }

    public function precheck(User $user, array $input): ?string
    {
        return Prospect::ownedBy($user)->whereKey($input['prospect_id'])->exists() ? null : 'Prospect introuvable parmi vos prospects.';
    }

    public function summarize(User $user, array $input): string
    {
        $p = Prospect::find($input['prospect_id']);
        $changes = [];
        if (! empty($input['stage'])) {
            $changes[] = 'étape → '.ProspectStage::from($input['stage'])->label();
        }
        if (! empty($input['interest_level'])) {
            $changes[] = 'intérêt → '.InterestLevel::from($input['interest_level'])->label();
        }
        if (! empty($input['needs'])) {
            $changes[] = 'besoins mis à jour';
        }

        return 'Mettre à jour '.($p?->full_name ?? 'le prospect').' : '.($changes ? implode(', ', $changes) : 'informations');
    }

    public function execute(User $user, array $input): array
    {
        $p = Prospect::ownedBy($user)->findOrFail($input['prospect_id']);
        $data = array_filter(collect($input)->except('prospect_id')->all(), fn ($v) => $v !== null);
        if (isset($data['interest_level'])) {
            $data['interest_evaluated_at'] = now();
        }
        $this->prospects->update($p, $data, $user);

        return ['prospect_id' => $p->id, 'message' => "Fiche de {$p->full_name} mise à jour."];
    }
}
