<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Importe le catalogue officiel FOREVER (fichier JSON produit à partir du
 * catalogue Côte d'Ivoire) dans les tables product_categories / products.
 *
 * - Mise à jour par référence (idempotent : relancer l'import ne crée pas
 *   de doublon, et restaure un produit supprimé si sa référence revient).
 * - Les produits de démonstration (référence « DEMO-… ») sont supprimés
 *   (suppression logique) sauf demande contraire.
 * - Aucune donnée n'est inventée : un champ absent du fichier reste vide.
 *   Les arguments commerciaux (selling_points) ne sont pas remplis : ils
 *   doivent être validés par un administrateur.
 */
class CatalogueImporter
{
    public const DEFAULT_FILE = 'database/data/forever_ci_catalogue_2023.json';

    /** @return array{source: array, products: array<int, array>} */
    public function load(?string $path = null): array
    {
        $path ??= base_path(self::DEFAULT_FILE);
        if (! is_file($path)) {
            throw new InvalidArgumentException("Fichier catalogue introuvable : {$path}");
        }

        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $this->validate($data);

        return $data;
    }

    /**
     * @return array{created: int, updated: int, restored: int, demo_removed: int, categories: int, not_in_file: array<int, string>}
     */
    public function import(array $data, bool $removeDemo = true, bool $dryRun = false): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'restored' => 0, 'demo_removed' => 0, 'categories' => 0, 'not_in_file' => []];
        $sourceUrl = $data['source']['url'] ?? null;
        $verifiedAt = $data['source']['extracted_at'] ?? now()->toDateString();

        DB::beginTransaction();
        try {
            $categoryIds = [];
            $order = 100;
            foreach ($data['products'] as $row) {
                $slug = $row['category_slug'];
                if (isset($categoryIds[$slug])) {
                    continue;
                }
                $category = ProductCategory::firstOrNew(['slug' => $slug]);
                if (! $category->exists) {
                    $category->fill(['name' => $row['category'], 'sort_order' => $order++])->save();
                    $stats['categories']++;
                }
                $categoryIds[$slug] = $category->id;
            }

            $references = [];
            foreach ($data['products'] as $row) {
                $references[] = $row['reference'];
                $product = Product::withTrashed()->firstOrNew(['reference' => $row['reference']]);
                $wasTrashed = $product->exists && $product->trashed();

                $product->fill([
                    'product_category_id' => $categoryIds[$row['category_slug']],
                    'name' => $row['name'],
                    'slug' => $this->uniqueSlug($row['name'], $product->id),
                    'description' => $row['description'] ?: null,
                    'format' => $row['format'] ?: null,
                    'price' => $row['price_fcfa'],
                    'currency' => $data['source']['currency'] ?? 'XOF',
                    'is_available' => true,
                    'usage_instructions' => $row['usage_instructions'] ?? null,
                    'image_path' => $row['image_url'] ?? null,
                    'official_source_url' => $sourceUrl,
                    'last_verified_at' => $verifiedAt,
                ]);
                if (! $product->exists) {
                    $product->selling_points = [];
                    $stats['created']++;
                } elseif ($product->isDirty()) {
                    $stats['updated']++;
                }
                $product->save();
                if ($wasTrashed) {
                    $product->restore();
                    $stats['restored']++;
                }
            }

            if ($removeDemo) {
                $stats['demo_removed'] = Product::where('reference', 'like', 'DEMO-%')->delete();
            }

            $stats['not_in_file'] = Product::whereNotIn('reference', $references)
                ->where('reference', 'not like', 'DEMO-%')
                ->pluck('reference')->all();

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $stats;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 2;
        while (Product::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function validate(mixed $data): void
    {
        if (! is_array($data) || ! isset($data['source'], $data['products']) || ! is_array($data['products'])) {
            throw new InvalidArgumentException('Format invalide : clés « source » et « products » attendues.');
        }

        $seen = [];
        foreach ($data['products'] as $i => $row) {
            foreach (['reference', 'name', 'category', 'category_slug'] as $key) {
                if (blank($row[$key] ?? null)) {
                    throw new InvalidArgumentException("Produit n°{$i} : champ « {$key} » manquant.");
                }
            }
            if (mb_strlen($row['reference']) > 40) {
                throw new InvalidArgumentException("Référence trop longue : {$row['reference']}");
            }
            if (isset($seen[$row['reference']])) {
                throw new InvalidArgumentException("Référence en double : {$row['reference']}");
            }
            $seen[$row['reference']] = true;
            $price = $row['price_fcfa'] ?? null;
            if ($price !== null && (! is_int($price) || $price <= 0)) {
                throw new InvalidArgumentException("Prix invalide pour {$row['reference']}");
            }
        }
    }
}
