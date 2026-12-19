<?php

namespace App\Console\Commands;

use App\Services\CatalogueImporter;
use Illuminate\Console\Command;

/**
 * Charge le catalogue officiel FOREVER Côte d'Ivoire dans la base.
 *
 *   php artisan codyng:import-catalogue              # fichier par défaut
 *   php artisan codyng:import-catalogue --dry-run    # simulation
 *   php artisan codyng:import-catalogue chemin.json --keep-demo
 */
class ImportForeverCatalogue extends Command
{
    protected $signature = 'codyng:import-catalogue
        {file? : Fichier JSON (défaut : database/data/forever_ci_catalogue_2023.json)}
        {--dry-run : Affiche le résultat sans rien enregistrer}
        {--keep-demo : Conserve les produits de démonstration DEMO-…}';

    protected $description = 'Importe le catalogue officiel FOREVER Côte d\'Ivoire (prix en FCFA)';

    public function handle(CatalogueImporter $importer): int
    {
        try {
            $data = $importer->load($this->argument('file'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $source = $data['source'];
        $this->line('Source : '.($source['title'] ?? '?'));
        $this->line('URL    : '.($source['url'] ?? '?'));

        $stats = $importer->import($data, ! $this->option('keep-demo'), (bool) $this->option('dry-run'));

        $this->table(['Créés', 'Mis à jour', 'Restaurés', 'Démo supprimés', 'Catégories créées'], [[
            $stats['created'], $stats['updated'], $stats['restored'], $stats['demo_removed'], $stats['categories'],
        ]]);

        if ($stats['not_in_file']) {
            $this->warn('Produits en base absents du fichier (laissés tels quels) : '.implode(', ', $stats['not_in_file']));
        }
        if ($this->option('dry-run')) {
            $this->warn('Simulation : aucune modification enregistrée.');
        }

        return self::SUCCESS;
    }
}
