<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Prospect;
use App\Models\ProspectInteraction;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rapports commerciaux (quotidien, hebdomadaire, mensuel, par produit,
 * par campagne, par commercial). Chiffres issus de la base uniquement,
 * avec comparaison à la période précédente.
 */
class ReportService
{
    public function __construct(private readonly CampaignService $campaigns) {}

    /** @return array{0: Carbon, 1: Carbon} */
    public static function periodBounds(string $period, ?Carbon $ref = null): array
    {
        $ref ??= now();

        return match ($period) {
            'day' => [$ref->copy()->startOfDay(), $ref->copy()->endOfDay()],
            'week' => [$ref->copy()->startOfWeek(), $ref->copy()->endOfWeek()],
            default => [$ref->copy()->startOfMonth(), $ref->copy()->endOfMonth()],
        };
    }

    public function period(User $user, string $period, ?Carbon $ref = null): array
    {
        [$from, $to] = self::periodBounds($period, $ref);
        $prevRef = match ($period) {
            'day' => $from->copy()->subDay(),
            'week' => $from->copy()->subWeek(),
            default => $from->copy()->subMonthNoOverflow(),
        };
        [$pFrom, $pTo] = self::periodBounds($period, $prevRef);

        $current = $this->metrics($user, $from, $to);
        $previous = $this->metrics($user, $pFrom, $pTo);

        $evolution = [];
        foreach ($current as $k => $v) {
            $p = $previous[$k];
            $evolution[$k] = $p ? round(($v - $p) / $p * 100, 1) : null;
        }

        return [
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'current' => $current,
            'previous' => $previous + ['from' => $pFrom->toDateString(), 'to' => $pTo->toDateString()],
            'evolution_percent' => $evolution,
            'top_products' => $this->products($user, $from, $to, 5),
        ];
    }

    public function metrics(User $user, Carbon $from, Carbon $to): array
    {
        $sales = Sale::visibleTo($user)->confirmed()->whereBetween('sold_at', [$from, $to]);

        return [
            'new_prospects' => Prospect::visibleTo($user)->withTrashed()->whereBetween('created_at', [$from, $to])->count(),
            'interactions' => ProspectInteraction::visibleTo($user)->where('type', '!=', 'stage_change')->whereBetween('occurred_at', [$from, $to])->count(),
            'sales_count' => (clone $sales)->count(),
            'revenue' => (float) (clone $sales)->sum('total_amount'),
            'new_customers' => (clone $sales)->distinct('customer_id')->count('customer_id'),
        ];
    }

    public function products(User $user, Carbon $from, Carbon $to, ?int $limit = null): array
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', 'confirmed')
            ->whereBetween('sales.sold_at', [$from, $to])
            ->when(! $user->canSeeAllData(), fn ($q) => $q->whereIn('sales.user_id', $user->visibleUserIds()))
            ->groupBy('products.id', 'products.name')
            ->selectRaw('products.id as product_id, products.name, SUM(sale_items.quantity) as quantity, SUM(sale_items.line_total) as revenue')
            ->orderByDesc('revenue')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get()
            ->map(fn ($r) => ['product_id' => $r->product_id, 'name' => $r->name, 'quantity' => (int) $r->quantity, 'revenue' => (float) $r->revenue])
            ->all();
    }

    public function campaigns(User $user): array
    {
        return Campaign::visibleTo($user)->latest()->limit(50)->get()
            ->map(fn (Campaign $c) => ['id' => $c->id, 'name' => $c->name, 'status' => $c->status->value] + $this->campaigns->results($c))
            ->sortByDesc('conversion_rate')->values()->all();
    }

    /** Performance par commercial (responsable : son équipe ; admin : tous). */
    public function team(User $user, Carbon $from, Carbon $to): array
    {
        $users = $user->canSeeAllData()
            ? User::query()->get(['id', 'name'])
            : User::whereIn('id', $user->visibleUserIds())->get(['id', 'name']);

        return $users->map(function (User $member) use ($from, $to) {
            $sales = Sale::where('user_id', $member->id)->confirmed()->whereBetween('sold_at', [$from, $to]);
            $prospects = Prospect::where('user_id', $member->id);
            $total = (clone $prospects)->count();
            $won = (clone $prospects)->whereIn('stage', ['won', 'loyal'])->count();

            return [
                'user_id' => $member->id,
                'name' => $member->name,
                'prospects' => $total,
                'new_prospects' => (clone $prospects)->whereBetween('created_at', [$from, $to])->count(),
                'interactions' => ProspectInteraction::where('user_id', $member->id)->whereBetween('occurred_at', [$from, $to])->count(),
                'sales_count' => (clone $sales)->count(),
                'revenue' => (float) (clone $sales)->sum('total_amount'),
                'conversion_rate' => $total ? round($won / $total * 100, 1) : null,
            ];
        })->sortByDesc('revenue')->values()->all();
    }
}
