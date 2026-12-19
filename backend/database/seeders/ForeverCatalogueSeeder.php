<?php

namespace Database\Seeders;

use App\Services\CatalogueImporter;
use Illuminate\Database\Seeder;

/**
 * Catalogue officiel FOREVER Côte d'Ivoire (catalogue produits 2023,
 * publié sur foreverliving.com). Exécuté aussi en production : ce sont
 * des données officielles, pas des données fictives.
 */
class ForeverCatalogueSeeder extends Seeder
{
    public function run(CatalogueImporter $importer): void
    {
        $importer->import($importer->load());
    }
}
