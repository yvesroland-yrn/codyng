<?php

namespace App\Ai\Tools;

use App\Models\User;
use App\Services\DashboardService;
use App\Services\ReportService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class GetDashboardStatsTool extends AgentTool
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly ReportService $reports,
    ) {}

    public function name(): string
    {
        return 'get_dashboard_stats';
    }

    public function description(): string
    {
        return "Statistiques commerciales réelles sur une période (jour, semaine, mois) : prospects, contacts, intérêt, conversions, ventes, chiffre d'affaires, comparaison avec la période précédente, meilleurs produits, résultats des campagnes.";
    }

    public function parameters(): array
    {
        return ['properties' => [
            'period' => ['type' => 'string', 'enum' => ['day', 'week', 'month']],
            'date' => ['type' => 'string', 'description' => 'Date de référence AAAA-MM-JJ (défaut : aujourd\'hui)'],
        ]];
    }

    public function rules(): array
    {
        return ['period' => ['nullable', Rule::in(['day', 'week', 'month'])], 'date' => ['nullable', 'date']];
    }

    public function execute(User $user, array $input): array
    {
        $period = $input['period'] ?? 'month';
        $ref = isset($input['date']) ? Carbon::parse($input['date']) : null;
        [$from, $to] = ReportService::periodBounds($period, $ref);
        $summary = $this->dashboard->summary($user, $from, $to);

        return [
            'periode' => $summary['period'],
            'indicateurs' => $summary['kpis'],
            'pipeline' => $summary['charts']['pipeline'],
            'rapport' => $this->reports->period($user, $period, $ref),
            'campagnes' => $this->reports->campaigns($user),
        ];
    }
}
