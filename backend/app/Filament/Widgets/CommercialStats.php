<?php

namespace App\Filament\Widgets;

use App\Services\DashboardService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

/**
 * Indicateurs du mois en cours, calculés sur les données enregistrées
 * et limités au périmètre de l'utilisateur (tout / son équipe).
 */
class CommercialStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Ce mois-ci';

    protected function getDescription(): ?string
    {
        return auth()->user()->canSeeAllData() ? 'Toute l\'organisation' : 'Votre équipe';
    }

    protected function getStats(): array
    {
        $summary = app(DashboardService::class)->summary(auth()->user(), now()->startOfMonth(), now());
        $k = $summary['kpis'];
        $sales = collect($summary['charts']['sales_by_day'])->pluck('value')->all();
        $newProspects = collect($summary['charts']['prospects_by_day'])->pluck('value')->all();

        return [
            Stat::make('Chiffre d\'affaires', Number::currency($k['revenue'], 'XOF', 'fr'))
                ->description($k['sales_count'].' vente'.($k['sales_count'] > 1 ? 's' : '').' confirmée'.($k['sales_count'] > 1 ? 's' : ''))
                ->descriptionIcon(Heroicon::OutlinedBanknotes)
                ->chart($sales)->color('success'),
            Stat::make('Nouveaux prospects', $k['prospects_new'])
                ->description($k['prospects_total'].' au total')
                ->descriptionIcon(Heroicon::OutlinedUserPlus)
                ->chart($newProspects)->color('primary'),
            Stat::make('Taux de conversion', $k['conversion_rate'] === null ? '—' : Number::format($k['conversion_rate'], 1, locale: 'fr').' %')
                ->description($k['converted'].' client'.($k['converted'] > 1 ? 's' : '').' convertis')
                ->descriptionIcon(Heroicon::OutlinedArrowTrendingUp),
            Stat::make('Relances dues', $k['follow_ups_due'])
                ->description('aujourd\'hui ou en retard')
                ->descriptionIcon(Heroicon::OutlinedBellAlert)
                ->color($k['follow_ups_due'] > 0 ? 'warning' : 'gray'),
        ];
    }
}
