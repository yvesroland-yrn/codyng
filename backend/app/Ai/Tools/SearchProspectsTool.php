<?php

namespace App\Ai\Tools;

use App\Enums\InterestLevel;
use App\Enums\ProspectStage;
use App\Models\Prospect;
use App\Models\User;
use Illuminate\Validation\Rule;

class SearchProspectsTool extends AgentTool
{
    public function name(): string
    {
        return 'search_prospects';
    }

    public function description(): string
    {
        return "Recherche dans les prospects enregistrés de l'utilisateur. Filtres optionnels : texte libre (nom, téléphone, ville, profession), étape du pipeline, niveau d'intérêt, ville, centre d'intérêt, uniquement jamais contactés, uniquement contactables.";
    }

    public function parameters(): array
    {
        return ['properties' => [
            'query' => ['type' => 'string', 'description' => 'Texte libre'],
            'stage' => ['type' => 'string', 'enum' => ProspectStage::values()],
            'interest_level' => ['type' => 'string', 'enum' => InterestLevel::values()],
            'city' => ['type' => 'string'],
            'interest' => ['type' => 'string', 'description' => "Centre d'intérêt, ex. bien-être"],
            'never_contacted' => ['type' => 'boolean'],
            'contactable_only' => ['type' => 'boolean'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
        ]];
    }

    public function rules(): array
    {
        return [
            'query' => ['nullable', 'string', 'max:100'],
            'stage' => ['nullable', Rule::in(ProspectStage::values())],
            'interest_level' => ['nullable', Rule::in(InterestLevel::values())],
            'city' => ['nullable', 'string', 'max:120'],
            'interest' => ['nullable', 'string', 'max:60'],
            'never_contacted' => ['nullable', 'boolean'],
            'contactable_only' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function execute(User $user, array $input): array
    {
        $q = Prospect::visibleTo($user)
            ->search($input['query'] ?? null)
            ->when($input['stage'] ?? null, fn ($q, $v) => $q->where('stage', $v))
            ->when($input['interest_level'] ?? null, fn ($q, $v) => $q->where('interest_level', $v))
            ->when($input['city'] ?? null, fn ($q, $v) => $q->where('city', 'like', $v))
            ->when($input['interest'] ?? null, fn ($q, $v) => $q->where('interests', 'like', '%'.$v.'%'))
            ->when($input['never_contacted'] ?? false, fn ($q) => $q->whereNull('last_contacted_at'))
            ->when($input['contactable_only'] ?? false, fn ($q) => $q->contactable());

        $total = (clone $q)->count();
        $items = $q->latest('updated_at')->limit($input['limit'] ?? 20)->get();

        return ['count' => $total, 'shown' => $items->count(), 'items' => $items->map(fn ($p) => Presenters::prospect($p))->all()];
    }
}
