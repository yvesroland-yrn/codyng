<?php

namespace App\Filament\Widgets;

use App\Services\DashboardService;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

/** Chiffre d'affaires confirmé par jour (périmètre de l'utilisateur). */
class SalesChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Chiffre d\'affaires (FCFA)';

    protected ?string $maxHeight = '260px';

    public ?string $filter = '30';

    protected function getFilters(): ?array
    {
        return ['7' => '7 derniers jours', '30' => '30 derniers jours', '90' => '90 derniers jours'];
    }

    protected function getData(): array
    {
        $days = (int) ($this->filter ?: 30);
        $summary = app(DashboardService::class)->summary(auth()->user(), now()->subDays($days - 1)->startOfDay(), now());
        $rows = collect($summary['charts']['sales_by_day']);

        return [
            'datasets' => [[
                'label' => 'CA confirmé',
                'data' => $rows->pluck('value')->all(),
                'borderColor' => '#14804A',
                'backgroundColor' => 'rgba(20, 128, 74, 0.15)',
                'fill' => true,
                'tension' => 0.3,
            ]],
            'labels' => $rows->map(fn ($r) => Carbon::parse($r['date'])->format('d/m'))->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['y' => ['beginAtZero' => true, 'suggestedMax' => 10000, 'ticks' => ['precision' => 0]]],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
