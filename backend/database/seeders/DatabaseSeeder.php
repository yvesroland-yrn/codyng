<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Production : rôles, permissions, données de référence et catalogue officiel.
     * Hors production : ajoute les comptes de test et la démo.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            ReferenceDataSeeder::class,
            ForeverCatalogueSeeder::class,
            MessageTemplateSeeder::class,
            AiProviderSeeder::class,
        ]);

        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
