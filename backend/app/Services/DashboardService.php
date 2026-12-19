<?php

namespace App\Services;

use App\Enums\InterestLevel;
use App\Enums\ProspectStage;
use App\Enums\ReminderStatus;
use App\Models\Prospect;
use App\Models\ProspectInteraction;
use App\Models\ProspectReminder;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Indicateurs du tableau de bord. Tous les chiffres sont calculés à partir
 * des données enregistrées : rien n'est estimé ni inventé.
 */
class DashboardService
{
    private const CONTACTED_STAGES = ['first_contact', 'interested', 'presentation', 'negotiation', 'won', 'loyal', 'lost'];

    private const CONVERTED_STAGES = ['won', 'loyal'];

    public function summary(User $user, Carbon $from, Carbon $to): array
    {
        $prospects = fn () => Prospect::visibleTo($user);
        $sales = fn () => Sale::visibleTo($user)->confirmed()->whereBetween('sold_at', [$from, $to]);

        $total = $prospects()->count();
        $converted = $prospects()->whereIn('stage', self::CONVERTED_STAGES)->count();

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'kpis' => [
                'prospects_total' => $total,
                'prospects_new' => $prospects()->whereBetween('created_at', [$from, $to])->count(),
                'to_contact' => $prospects()->contactable()->whereIn('stage', ['new', 'identified'])->count(),
                'contacted' => $prospects()->whereIn('stage', self::CONTACTED_STAGES)->count(),
                'interested' => $prospects()->whereIn('interest_level', [InterestLevel::VeryInterested->value, InterestLevel::Interested->value])->count(),
                'very_interested' => $prospects()->contactable()->where('interest_level', InterestLevel::VeryInterested->value)->count(),
                'converted' => $converted,
                'follow_ups_due' => ProspectReminder::visibleTo($user)->pending()->where('due_at', '<=', now()->endOfDay())->count(),
                'sales_count' => $sales()->count(),
                'revenue' => (float) $sales()->sum('total_amount'),
                'currency' => 'XOF',
                'conversion_rate' => $total ? round($converted / $total * 100, 1) : null,
                'activities_today' => ProspectInteraction::visibleTo($user)->whereDate('occurred_at', today())->count(),
            ],
            'charts' => [
                'prospects_by_day' => $this->countByDay(Prospect::visibleTo($user)->withTrashed(), 'created_at', $from, $to),
                'sales_by_day' => $this->sumByDay(Sale::visibleTo($user)->confirmed(), $from, $to),
                'pipeline' => $this->pipeline($user),
                'prospects_by_interest' => $this->byInterest($user),
                'prospects_by_source' => $this->bySource($user),
                'conversions_by_week' => $this->conversionsByWeek($user, $from, $to),
            ],
        ];
    }

    /**
     * Résumé du jour en langage naturel, construit uniquement avec les chiffres
     * réels (la version enrichie par l'IA s'appuiera sur ces mêmes données).
     */
    public function dailyBriefing(User $user): array
    {
        $toContact = Prospect::visibleTo($user)->ownedBy($user)->contactable()->whereIn('stage', ['new', 'identified'])->count();
        $due = ProspectReminder::with('prospect')->ownedBy($user)->pending()->where('due_at', '<=', now()->endOfDay())->orderBy('due_at')->get();
        $hot = Prospect::ownedBy($user)->contactable()->where('interest_level', InterestLevel::VeryInterested->value)
            ->whereNotIn('stage', self::CONVERTED_STAGES)->orderByDesc('updated_at')->limit(5)->get();

        $firstName = explode(' ', trim($user->name))[0];
        $text = sprintf(
            'Bonjour %s ! Aujourd\'hui, vous avez %d %s à contacter, %d %s en attente et %d %s.',
            $firstName,
            $toContact, $toContact > 1 ? 'prospects' : 'prospect',
            $due->count(), $due->count() > 1 ? 'relances' : 'relance',
            $hot->count(), $hot->count() > 1 ? 'prospects très intéressés' : 'prospect très intéressé',
        );

        $actions = collect()
            ->merge($due->take(5)->map(fn ($r) => [
                'kind' => 'reminder',
                'label' => "{$r->type->label()} : {$r->prospect->full_name}",
                'prospect_id' => $r->prospect_id,
                'reminder_id' => $r->id,
                'overdue' => $r->due_at->isPast(),
            ]))
            ->merge($hot->map(fn ($p) => [
                'kind' => 'hot_prospect',
                'label' => "Proposer une présentation à {$p->full_name} (très intéressé)",
                'prospect_id' => $p->id,
            ]))
            ->take(8)->values();

        return ['text' => $text, 'priority_actions' => $actions];
    }

    private function countByDay($query, string $column, Carbon $from, Carbon $to): Collection
    {
        $rows = $query->whereBetween($column, [$from, $to])
            ->selectRaw("DATE({$column}) as day, COUNT(*) as value")->groupBy('day')->pluck('value', 'day');

        return $this->fillDays($rows, $from, $to);
    }

    private function sumByDay($query, Carbon $from, Carbon $to): Collection
    {
        $rows = $query->whereBetween('sold_at', [$from, $to])
            ->selectRaw('DATE(sold_at) as day, SUM(total_amount) as value')->groupBy('day')->pluck('value', 'day');

        return $this->fillDays($rows, $from, $to)->map(fn ($r) => [...$r, 'value' => (float) $r['value']]);
    }

    /** Une valeur par jour, y compris les jours à zéro (pour les graphiques). */
    private function fillDays(Collection $rows, Carbon $from, Carbon $to): Collection
    {
        $days = collect();
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $key = $d->toDateString();
            $days->push(['date' => $key, 'value' => (int) ($rows[$key] ?? 0)]);
        }

        return $days;
    }

    private function pipeline(User $user): Collection
    {
        $counts = Prospect::visibleTo($user)->selectRaw('stage, COUNT(*) as n')->groupBy('stage')->pluck('n', 'stage');

        return collect(ProspectStage::cases())->map(fn ($s) => [
            'key' => $s->value, 'label' => $s->label(), 'value' => (int) ($counts[$s->value] ?? 0),
        ]);
    }

    private function byInterest(User $user): Collection
    {
        $counts = Prospect::visibleTo($user)->selectRaw('interest_level, COUNT(*) as n')->groupBy('interest_level')->pluck('n', 'interest_level');

        return collect(InterestLevel::cases())->map(fn ($l) => [
            'key' => $l->value, 'label' => $l->label(), 'value' => (int) ($counts[$l->value] ?? 0),
        ])->push(['key' => 'unknown', 'label' => 'Non qualifié', 'value' => (int) ($counts[''] ?? 0)]);
    }

    private function bySource(User $user): Collection
    {
        return Prospect::visibleTo($user)
            ->leftJoin('prospect_sources', 'prospect_sources.id', '=', 'prospects.prospect_source_id')
            ->selectRaw("COALESCE(prospect_sources.name, 'Non renseignée') as label, COUNT(*) as value")
            ->groupBy('label')->orderByDesc('value')->get()
            ->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->value]);
    }

    /** Nombre de ventes et de nouveaux clients par semaine (calcul en PHP, portable MySQL/SQLite). */
    private function conversionsByWeek(User $user, Carbon $from, Carbon $to): Collection
    {
        return Sale::visibleTo($user)->confirmed()->whereBetween('sold_at', [$from, $to])->get(['sold_at', 'customer_id'])
            ->groupBy(fn ($s) => $s->sold_at->copy()->startOfWeek()->toDateString())
            ->map(fn ($g, $week) => ['week' => $week, 'sales' => $g->count(), 'customers' => $g->pluck('customer_id')->unique()->count()])
            ->sortKeys()->values();
    }
}
