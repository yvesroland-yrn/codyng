<?php

namespace App\Filament\Widgets;

use App\Enums\ProspectStage;
use App\Models\Prospect;
use Filament\Widgets\ChartWidget;

/** Répartition des prospects par étape du pipeline. */
class PipelineChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Pipeline commercial';

    protected ?string $maxHeight = '260px';

    protected function getData(): array
    {
        $counts = Prospect::visibleTo(auth()->user())
            ->selectRaw('stage, COUNT(*) as n')->groupBy('stage')->pluck('n', 'stage');
        $stages = ProspectStage::cases();

        return [
            'datasets' => [[
                'label' => 'Prospects',
                'data' => array_map(fn (ProspectStage $s) => (int) ($counts[$s->value] ?? 0), $stages),
                'backgroundColor' => array_map(fn (ProspectStage $s) => match ($s) {
                    ProspectStage::Won, ProspectStage::Loyal => '#14804A',
                    ProspectStage::Lost => '#B42318',
                    ProspectStage::Negotiation, ProspectStage::Presentation => '#E0A100',
                    default => '#94A3B8',
                }, $stages),
            ]],
            'labels' => array_map(fn (ProspectStage $s) => $s->label(), $stages),
        ];
    }

    protected function getOptions(): array
    {
        return ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['ticks' => ['precision' => 0]]]];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
