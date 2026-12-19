<?php

namespace App\Ai\Tools;

use App\Models\Product;
use App\Models\User;

class SearchProductsTool extends AgentTool
{
    public function name(): string
    {
        return 'search_products';
    }

    public function description(): string
    {
        return "Recherche dans le catalogue officiel FOREVER (nom, référence, description, arguments autorisés) et par catégorie (Aloe Vera, Nutrition, Bien-être, Soins de la peau, Hygiène, Beauté, Produits du quotidien). Renvoie uniquement les informations officielles enregistrées. Sans paramètre : tout le catalogue disponible.";
    }

    public function parameters(): array
    {
        return ['properties' => [
            'query' => ['type' => 'string'],
            'category' => ['type' => 'string'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
        ]];
    }

    public function rules(): array
    {
        return [
            'query' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function execute(User $user, array $input): array
    {
        $items = Product::with('category')->available()
            ->search($input['query'] ?? null)
            ->when($input['category'] ?? null, fn ($q, $c) => $q->whereHas('category', fn ($q) => $q->where('name', 'like', "%{$c}%")))
            ->orderBy('name')->limit($input['limit'] ?? 20)->get();

        return [
            'count' => $items->count(),
            'items' => $items->map(fn ($p) => Presenters::product($p))->all(),
            'rappel' => 'Utilise uniquement ces informations officielles ; aucune allégation médicale.',
        ];
    }
}
