<?php

namespace App\Ai\Customer\Tools;

use App\Ai\Customer\CustomerPrompt;
use App\Models\InboxConversation;
use App\Models\Product;
use Illuminate\Support\Str;

class SearchProducts extends CustomerTool
{
    private const DETAILED = 8;

    public function name(): string
    {
        return 'search_products';
    }

    public function description(): string
    {
        return 'Cherche dans le catalogue les produits, leurs prix et leur disponibilité. Donne un ou plusieurs mots (nom, catégorie, usage). Sans mot, ou sans résultat, renvoie la liste complète des noms et des prix.';
    }

    public function properties(): array
    {
        return ['query' => ['type' => 'string', 'description' => 'Mots recherchés, par exemple « gel aloe » ou « visage »']];
    }

    public function rules(): array
    {
        return ['query' => ['nullable', 'string', 'max:100']];
    }

    public function execute(InboxConversation $conversation, array $input): array
    {
        $products = Product::with('category')->orderBy('name')->get();
        $words = collect(preg_split('/\W+/', $this->plain($input['query'] ?? ''), flags: PREG_SPLIT_NO_EMPTY))
            ->reject(fn ($word) => strlen($word) < 3)->map(fn ($word) => rtrim($word, 's'))->unique();

        // Le nom compte plus que la description ; accents et pluriels sont ignorés.
        $matches = $words->isEmpty() ? collect() : $products
            ->map(fn (Product $p) => ['product' => $p, 'score' => $words->sum(fn ($word) => (str_contains($this->plain("{$p->name} {$p->reference}"), $word) ? 3 : 0)
                + (str_contains($this->plain((string) $p->category?->name), $word) ? 2 : 0)
                + (str_contains($this->plain($p->description.' '.implode(' ', $p->selling_points ?? [])), $word) ? 1 : 0))])
            ->where('score', '>', 0)->sortByDesc('score')->pluck('product');

        if ($matches->isEmpty()) {
            return [
                'resultat' => $words->isEmpty() ? 'Catalogue complet.' : 'Aucun produit ne correspond à ces mots. Voici tout le catalogue.',
                'catalogue' => $products->where('is_available', true)
                    ->map(fn (Product $p) => "{$p->id} | {$p->name} | {$p->category?->name} | {$this->price($p)}")->values()->all(),
            ];
        }

        return [
            'produits' => $matches->take(self::DETAILED)->map(fn (Product $p) => array_filter([
                'product_id' => $p->id,
                'nom' => $p->name,
                'categorie' => $p->category?->name,
                'prix' => $this->price($p),
                'format' => $p->format,
                'disponible' => $p->is_available ? 'oui' : 'non, en rupture',
                'description' => $p->description,
                'arguments' => $p->selling_points,
                'composition' => $p->composition,
                'utilisation' => $p->usage_instructions,
            ], filled(...)))->values()->all(),
            'autres_resultats' => $matches->slice(self::DETAILED)->pluck('name')->values()->all(),
        ];
    }

    private function price(Product $product): string
    {
        return $product->price !== null ? CustomerPrompt::money($product->price) : 'prix à demander à un conseiller';
    }

    private function plain(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
