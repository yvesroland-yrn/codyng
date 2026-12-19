<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /** Rapport quotidien / hebdomadaire / mensuel avec comparaison. */
    public function period(Request $request): JsonResponse
    {
        $f = $request->validate([
            'period' => ['nullable', Rule::in(['day', 'week', 'month'])],
            'date' => ['nullable', 'date'],
        ]);

        return response()->json($this->reports->period(
            $request->user(), $f['period'] ?? 'month', isset($f['date']) ? Carbon::parse($f['date']) : null
        ));
    }

    public function products(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        return response()->json(['from' => $from->toDateString(), 'to' => $to->toDateString(),
            'data' => $this->reports->products($request->user(), $from, $to)]);
    }

    public function campaigns(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->campaigns($request->user())]);
    }

    public function team(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('reports.view_team') || $user->can('reports.view_global'), 403);
        [$from, $to] = $this->range($request);

        return response()->json(['from' => $from->toDateString(), 'to' => $to->toDateString(),
            'data' => $this->reports->team($user, $from, $to)]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        $f = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return [
            isset($f['from']) ? Carbon::parse($f['from'])->startOfDay() : now()->startOfMonth(),
            isset($f['to']) ? Carbon::parse($f['to'])->endOfDay() : now()->endOfDay(),
        ];
    }
}
