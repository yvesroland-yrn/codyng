<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly ReportService $reports,
    ) {}

    /** period = day | week | month (défaut), ou from/to explicites (90 jours max). */
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'period' => ['nullable', Rule::in(['day', 'week', 'month'])],
            'from' => ['nullable', 'date', 'required_with:to'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        if (isset($f['from'])) {
            $from = Carbon::parse($f['from'])->startOfDay();
            $to = Carbon::parse($f['to'])->endOfDay();
            abort_if($from->diffInDays($to) > 90, 422, 'Période limitée à 90 jours.');
        } else {
            [$from, $to] = ReportService::periodBounds($f['period'] ?? 'month');
        }

        return response()->json([
            'briefing' => $this->dashboard->dailyBriefing($request->user()),
            ...$this->dashboard->summary($request->user(), $from, $to),
        ]);
    }

    public function briefing(Request $request): JsonResponse
    {
        return response()->json($this->dashboard->dailyBriefing($request->user()));
    }
}
