<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProspectStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Prospect\MoveStageRequest;
use App\Http\Requests\Prospect\StoreProspectRequest;
use App\Http\Resources\ProspectResource;
use App\Models\Prospect;
use App\Services\ActivityLogger;
use App\Services\DuplicateDetector;
use App\Services\ProspectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ProspectController extends Controller
{
    public function __construct(
        private readonly ProspectService $service,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Liste filtrable : search, stage, interest_level, city, source_id,
     * follow_up_due (bool), contactable (bool), sort, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Prospect::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'stage' => ['nullable', Rule::enum(ProspectStage::class)],
            'interest_level' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:120'],
            'source_id' => ['nullable', 'integer'],
            'follow_up_due' => ['nullable', 'boolean'],
            'contactable' => ['nullable', 'boolean'],
            'mine' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['recent', 'name', 'follow_up', 'last_contact'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $query = Prospect::query()->with('source')
            ->visibleTo($user)
            ->when($filters['mine'] ?? false, fn ($q) => $q->ownedBy($user))
            ->search($filters['search'] ?? null)
            ->when($filters['stage'] ?? null, fn ($q, $v) => $q->where('stage', $v))
            ->when($filters['interest_level'] ?? null, fn ($q, $v) => $q->where('interest_level', $v))
            ->when($filters['city'] ?? null, fn ($q, $v) => $q->where('city', $v))
            ->when($filters['source_id'] ?? null, fn ($q, $v) => $q->where('prospect_source_id', $v))
            ->when($filters['follow_up_due'] ?? false, fn ($q) => $q->followUpDue())
            ->when($filters['contactable'] ?? false, fn ($q) => $q->contactable());

        match ($filters['sort'] ?? 'recent') {
            'name' => $query->orderBy('first_name')->orderBy('last_name'),
            'follow_up' => $query->orderByRaw('next_follow_up_at IS NULL')->orderBy('next_follow_up_at'),
            'last_contact' => $query->orderByDesc('last_contacted_at'),
            default => $query->latest(),
        };

        return ProspectResource::collection($query->paginate($filters['per_page'] ?? 25)->withQueryString());
    }

    public function store(StoreProspectRequest $request): JsonResponse
    {
        $this->authorize('create', Prospect::class);
        $prospect = $this->service->create($request->user(), $request->validated());

        return (new ProspectResource($prospect->load('source')))->response()->setStatusCode(201);
    }

    public function show(Prospect $prospect): ProspectResource
    {
        $this->authorize('view', $prospect);

        return new ProspectResource($prospect->load([
            'source',
            'interactions' => fn ($q) => $q->limit(50),
            'notes',
            'reminders' => fn ($q) => $q->where('status', 'pending'),
        ]));
    }

    public function update(StoreProspectRequest $request, Prospect $prospect): ProspectResource
    {
        $this->authorize('update', $prospect);
        $prospect = $this->service->update($prospect, $request->validated(), $request->user());

        return new ProspectResource($prospect->load('source'));
    }

    /** Archivage (suppression logique). */
    public function destroy(Request $request, Prospect $prospect): JsonResponse
    {
        $this->authorize('delete', $prospect);
        $prospect->delete();
        $this->logger->log('prospect.archived', $prospect);

        return response()->json(['message' => 'Prospect archivé.']);
    }

    public function restore(int $id): ProspectResource
    {
        $prospect = Prospect::onlyTrashed()->findOrFail($id);
        $this->authorize('restore', $prospect);
        $prospect->restore();

        return new ProspectResource($prospect);
    }

    /**
     * Effacement définitif des données personnelles (droit à l'oubli).
     * Les ventes sont conservées pour la comptabilité, sans lien au prospect.
     */
    public function erase(Request $request, int $id): JsonResponse
    {
        $prospect = Prospect::withTrashed()->findOrFail($id);
        $this->authorize('forceDelete', $prospect);
        $this->logger->log('prospect.erased', null, ['prospect_id' => $prospect->id]);
        $prospect->forceDelete();

        return response()->json(['message' => 'Données du prospect effacées définitivement.']);
    }

    /** Vérifie avant saisie si un contact existe déjà. */
    public function checkDuplicates(Request $request, DuplicateDetector $detector): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:32', 'required_without:email'],
            'email' => ['nullable', 'email'],
            'country' => ['nullable', 'string', 'size:2'],
        ]);

        $found = $detector->findFor($request->user(), $data['phone'] ?? null, $data['email'] ?? null, strtoupper($data['country'] ?? 'CI'));

        return response()->json([
            'has_duplicates' => $found->isNotEmpty(),
            'duplicates' => ProspectResource::collection($found),
        ]);
    }

    /** Déplacement dans le pipeline (glisser-déposer du Kanban). */
    public function moveStage(MoveStageRequest $request, Prospect $prospect): ProspectResource
    {
        $this->authorize('update', $prospect);
        $prospect = $this->service->moveToStage(
            $prospect,
            ProspectStage::from($request->input('stage')),
            $request->user(),
            $request->input('lost_reason'),
        );

        return new ProspectResource($prospect);
    }

    public function optOut(Request $request, Prospect $prospect): ProspectResource
    {
        $this->authorize('update', $prospect);

        return new ProspectResource($this->service->optOut($prospect, $request->user()));
    }

    /** Vue Kanban : prospects regroupés par étape (20 par colonne). */
    public function pipeline(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Prospect::class);
        $user = $request->user();

        $counts = Prospect::visibleTo($user)
            ->selectRaw('stage, COUNT(*) as total')->groupBy('stage')->pluck('total', 'stage');

        $columns = collect(ProspectStage::cases())->map(fn (ProspectStage $stage) => [
            'stage' => ['value' => $stage->value, 'label' => $stage->label()],
            'total' => (int) ($counts[$stage->value] ?? 0),
            'prospects' => ProspectResource::collection(
                Prospect::visibleTo($user)->where('stage', $stage->value)->latest('updated_at')->limit(20)->get()
            ),
        ]);

        return response()->json(['data' => $columns]);
    }
}
