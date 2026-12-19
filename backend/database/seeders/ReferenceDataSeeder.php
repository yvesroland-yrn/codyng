<?php

namespace Database\Seeders;

use App\Models\ProductCategory;
use App\Models\ProspectSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Données de référence nécessaires en production : sources de prospects
 * et catégories du catalogue. Aucune donnée personnelle ni produit fictif.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $sources = [
            ['Saisie manuelle', 'manual'],
            ['Import Excel / CSV', 'import'],
            ['Formulaire de collecte', 'form'],
            ['Campagne publicitaire', 'campaign'],
            ['Recommandation client', 'referral'],
            ['Source publique autorisée', 'public'],
        ];
        foreach ($sources as [$name, $type]) {
            ProspectSource::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'type' => $type]);
        }

        $categories = ['Aloe Vera', 'Nutrition', 'Bien-être', 'Soins de la peau', 'Hygiène', 'Beauté', 'Produits du quotidien'];
        foreach ($categories as $i => $name) {
            ProductCategory::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'sort_order' => $i + 1]);
        }
    }
}
