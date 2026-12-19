<?php

namespace App\Ai\Tools;

use App\Models\Campaign;
use App\Models\User;
use App\Services\CampaignService;

class CreateCampaignTool extends AgentTool
{
    public function __construct(private readonly CampaignService $campaigns) {}

    public function name(): string
    {
        return 'create_campaign';
    }

    public function description(): string
    {
        return 'Propose la création d\'une campagne de prospection (nom, objectif, public cible, dates, produits, prospects ciblés). Les prospects non contactables sont exclus. Nécessite la confirmation de l\'utilisateur.';
    }

    public function requiresConfirmation(): bool
    {
        return true;
    }

    public function permission(): string
    {
        return 'campaigns.manage';
    }

    public function parameters(): array
    {
        return ['properties' => [
            'name' => ['type' => 'string'],
            'objective' => ['type' => 'string'],
            'target_audience' => ['type' => 'string'],
            'starts_on' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
            'ends_on' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
            'product_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
            'prospect_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
        ], 'required' => ['name']];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'objective' => ['nullable', 'string', 'max:2000'],
            'target_audience' => ['nullable', 'string', 'max:2000'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'prospect_ids' => ['nullable', 'array', 'max:500'],
            'prospect_ids.*' => ['integer'],
        ];
    }

    public function summarize(User $user, array $input): string
    {
        $n = count($input['prospect_ids'] ?? []);

        return "Créer la campagne « {$input['name']} »".($n ? " avec {$n} prospect(s) ciblé(s)" : '');
    }

    public function execute(User $user, array $input): array
    {
        $campaign = Campaign::create([
            'user_id' => $user->id,
            'name' => $input['name'],
            'objective' => $input['objective'] ?? null,
            'target_audience' => $input['target_audience'] ?? null,
            'starts_on' => $input['starts_on'] ?? null,
            'ends_on' => $input['ends_on'] ?? null,
        ]);
        $campaign->products()->sync($input['product_ids'] ?? []);
        $result = $input['prospect_ids'] ?? [] ? $this->campaigns->addProspects($campaign, $input['prospect_ids']) : ['added' => 0, 'skipped' => []];

        return ['campaign_id' => $campaign->id, 'message' => "Campagne « {$campaign->name} » créée ({$result['added']} prospect(s) ajouté(s))."] + $result;
    }
}
