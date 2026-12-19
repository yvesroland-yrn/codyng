<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CampaignStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignResource;
use App\Http\Resources\ProspectResource;
use App\Models\Campaign;
use App\Models\Prospect;
use App\Services\CampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class CampaignController extends Controller
{
    public function __construct(private readonly CampaignService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('campaigns.manage'), 403);
        $status = $request->validate(['status' => ['nullable', Rule::enum(CampaignStatus::class)]])['status'] ?? null;

        return CampaignResource::collection(
            Campaign::visibleTo($request->user())->with('products')->withCount('prospects')
                ->when($status, fn ($q, $s) => $q->where('status', $s))
                ->latest()->paginate(30)
        );
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('campaigns.manage'), 403);
        $data = $this->validated($request, true);

        $campaign = Campaign::create([...collect($data)->except('product_ids')->all(), 'user_id' => $request->user()->id]);
        $campaign->products()->sync($data['product_ids'] ?? []);

        return (new CampaignResource($campaign->load('products')))->response()->setStatusCode(201);
    }

    public function show(Request $request, Campaign $campaign): JsonResponse
    {
        abort_unless($request->user()->canAccessOwnedRecord($campaign->user_id), 403);

        return response()->json([
            'data' => new CampaignResource($campaign->load('products')->loadCount('prospects')),
            'results' => $this->service->results($campaign),
        ]);
    }

    public function update(Request $request, Campaign $campaign): CampaignResource
    {
        $this->authorizeOwner($request, $campaign);
        $data = $this->validated($request, false);
        $campaign->update(collect($data)->except('product_ids')->all());
        if (array_key_exists('product_ids', $data)) {
            $campaign->products()->sync($data['product_ids'] ?? []);
        }

        return new CampaignResource($campaign->load('products'));
    }

    public function destroy(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeOwner($request, $campaign);
        $campaign->delete();

        return response()->json(['message' => 'Campagne supprimée.']);
    }

    public function prospects(Request $request, Campaign $campaign): AnonymousResourceCollection
    {
        abort_unless($request->user()->canAccessOwnedRecord($campaign->user_id), 403);

        return ProspectResource::collection($campaign->prospects()->paginate(50));
    }

    public function addProspects(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeOwner($request, $campaign);
        $ids = $request->validate([
            'prospect_ids' => ['required', 'array', 'min:1', 'max:500'],
            'prospect_ids.*' => ['integer'],
        ])['prospect_ids'];

        return response()->json($this->service->addProspects($campaign, $ids));
    }

    public function updateProspect(Request $request, Campaign $campaign, Prospect $prospect): JsonResponse
    {
        $this->authorizeOwner($request, $campaign);
        $status = $request->validate([
            'status' => ['required', Rule::in(['targeted', 'contacted', 'interested', 'converted', 'declined'])],
        ])['status'];

        $updated = $campaign->campaignProspects()->where('prospect_id', $prospect->id)->update([
            'status' => $status,
            'contacted_at' => in_array($status, ['contacted', 'interested', 'declined'], true) ? now() : null,
            'converted_at' => $status === 'converted' ? now() : null,
        ]);
        abort_if($updated === 0, 404, 'Ce prospect ne fait pas partie de la campagne.');

        return response()->json(['message' => 'Statut mis à jour.', 'results' => $this->service->results($campaign)]);
    }

    public function removeProspect(Request $request, Campaign $campaign, Prospect $prospect): JsonResponse
    {
        $this->authorizeOwner($request, $campaign);
        $campaign->prospects()->detach($prospect->id);

        return response()->json(['message' => 'Prospect retiré de la campagne.']);
    }

    private function validated(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$req, 'string', 'max:160'],
            'objective' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'target_audience' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'starts_on' => ['sometimes', 'nullable', 'date'],
            'ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['sometimes', Rule::enum(CampaignStatus::class)],
            'target_conversions' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ]);
    }

    private function authorizeOwner(Request $request, Campaign $campaign): void
    {
        abort_unless($request->user()->can('campaigns.manage')
            && ($campaign->user_id === $request->user()->id || $request->user()->canSeeAllData()), 403);
    }
}
