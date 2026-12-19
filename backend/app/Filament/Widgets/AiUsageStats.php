<?php

namespace App\Filament\Widgets;

use App\Models\AiProvider;
use App\Models\AiUsageLog;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

/** Consommation IA du mois (réservé à la configuration IA et aux journaux). */
class AiUsageStats extends StatsOverviewWidget
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Intelligence artificielle (mois en cours)';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user->can('ai.configure') || $user->can('logs.view');
    }

    protected function getStats(): array
    {
        $month = AiUsageLog::query()->where('created_at', '>=', now()->startOfMonth());
        $calls = (clone $month)->count();
        $errors = (clone $month)->where('status', 'error')->count();
        $cost = (float) (clone $month)->sum('cost_usd');
        $users = (clone $month)->distinct('user_id')->count('user_id');
        $default = AiProvider::where('is_default', true)->first();

        return [
            Stat::make('Appels IA', Number::format($calls, locale: 'fr'))
                ->description($errors ? "{$errors} en erreur" : 'aucune erreur')
                ->color($errors ? 'danger' : 'success')
                ->descriptionIcon(Heroicon::OutlinedCpuChip),
            Stat::make('Coût estimé', Number::currency($cost, 'USD', 'fr'))
                ->description('d\'après les prix configurés')
                ->descriptionIcon(Heroicon::OutlinedCurrencyDollar),
            Stat::make('Utilisateurs actifs', $users)->description('ont utilisé l\'IA ce mois-ci'),
            Stat::make('Fournisseur par défaut', $default?->name ?? 'Aucun')
                ->description($default ? ($default->driver === 'fake' || $default->hasApiKey() ? $default->model : 'Clé API manquante') : 'À configurer')
                ->color($default && ($default->driver === 'fake' || $default->hasApiKey()) ? 'gray' : 'danger'),
        ];
    }
}
