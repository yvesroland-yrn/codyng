<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InteractionType;
use App\Enums\ReminderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\StoreReminderRequest;
use App\Http\Resources\ProspectReminderResource;
use App\Http\Resources\ProspectResource;
use App\Models\Prospect;
use App\Models\ProspectReminder;
use App\Services\ReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ReminderController extends Controller
{
    public function __construct(private readonly ReminderService $service) {}

    /** Filtres : status (défaut pending), from, to, prospect_id, overdue. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::enum(ReminderStatus::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'prospect_id' => ['nullable', 'integer'],
            'overdue' => ['nullable', 'boolean'],
        ]);

        $reminders = ProspectReminder::with('prospect')
            ->visibleTo($request->user())
            ->where('status', $f['status'] ?? ReminderStatus::Pending->value)
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('due_at', '>=', Carbon::parse($v)))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('due_at', '<=', Carbon::parse($v)->endOfDay()))
            ->when($f['prospect_id'] ?? null, fn ($q, $v) => $q->where('prospect_id', $v))
            ->when($f['overdue'] ?? false, fn ($q) => $q->where('due_at', '<', now()))
            ->orderBy('due_at')
            ->paginate(50);

        return ProspectReminderResource::collection($reminders);
    }

    /** Calendrier commercial : relances en attente groupées par jour sur un mois. */
    public function calendar(Request $request): JsonResponse
    {
        $f = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $start = Carbon::createFromFormat('Y-m', $f['month'] ?? now()->format('Y-m'))->startOfMonth();

        $days = ProspectReminder::with('prospect')
            ->visibleTo($request->user())
            ->whereIn('status', [ReminderStatus::Pending->value, ReminderStatus::Done->value])
            ->whereBetween('due_at', [$start, $start->copy()->endOfMonth()])
            ->orderBy('due_at')
            ->get()
            ->groupBy(fn ($r) => $r->due_at->toDateString())
            ->map(fn ($items, $day) => [
                'date' => $day,
                'count' => $items->count(),
                'reminders' => ProspectReminderResource::collection($items),
            ])->values();

        return response()->json(['month' => $start->format('Y-m'), 'data' => $days]);
    }

    public function suggestions(Request $request): JsonResponse
    {
        $items = $this->service->suggestions($request->user());

        return response()->json(['data' => $items->map(fn ($s) => [
            'prospect' => new ProspectResource($s['prospect']),
            'reason' => $s['reason'],
            'days_since_contact' => $s['days_since_contact'],
        ])]);
    }

    public function store(StoreReminderRequest $request): JsonResponse
    {
        $prospect = Prospect::findOrFail($request->integer('prospect_id'));
        $this->authorize('update', $prospect);

        $reminder = $this->service->schedule($prospect, $request->user(), $request->validated());

        return (new ProspectReminderResource($reminder->load('prospect')))->response()->setStatusCode(201);
    }

    public function update(StoreReminderRequest $request, ProspectReminder $reminder): ProspectReminderResource
    {
        $this->authorizeReminder($request, $reminder);

        return new ProspectReminderResource($this->service->reschedule($reminder, $request->validated()));
    }

    public function complete(Request $request, ProspectReminder $reminder): ProspectReminderResource
    {
        $this->authorizeReminder($request, $reminder);
        $data = $request->validate([
            'interaction_type' => ['nullable', Rule::enum(InteractionType::class)->except([InteractionType::StageChange])],
            'summary' => ['nullable', 'string', 'max:500'],
            'outcome' => ['nullable', 'string', 'max:120'],
            'next_due_at' => ['nullable', 'date', 'after:now'],
            'next_note' => ['nullable', 'string', 'max:500'],
        ]);
        abort_if($reminder->status !== ReminderStatus::Pending, 422, 'Cette relance n\'est plus en attente.');

        return new ProspectReminderResource($this->service->complete($reminder, $request->user(), $data));
    }

    public function cancel(Request $request, ProspectReminder $reminder): ProspectReminderResource
    {
        $this->authorizeReminder($request, $reminder);

        return new ProspectReminderResource($this->service->cancel($reminder));
    }

    private function authorizeReminder(Request $request, ProspectReminder $reminder): void
    {
        $reminder->loadMissing('prospect');
        $this->authorize('update', $reminder->prospect);
    }
}
