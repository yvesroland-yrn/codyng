<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SaleResource;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Prospect;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class SaleController extends Controller
{
    public function __construct(private readonly SaleService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('sales.manage'), 403);
        $f = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'customer_id' => ['nullable', 'integer'], 'campaign_id' => ['nullable', 'integer'],
        ]);

        return SaleResource::collection(
            Sale::with(['customer', 'items.product'])
                ->visibleTo($request->user())
                ->when($f['from'] ?? null, fn ($q, $v) => $q->where('sold_at', '>=', Carbon::parse($v)))
                ->when($f['to'] ?? null, fn ($q, $v) => $q->where('sold_at', '<=', Carbon::parse($v)->endOfDay()))
                ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
                ->when($f['campaign_id'] ?? null, fn ($q, $v) => $q->where('campaign_id', $v))
                ->latest('sold_at')
                ->paginate(30)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('sales.manage'), 403);
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id', 'required_without:prospect_id'],
            'prospect_id' => ['nullable', 'integer', 'exists:prospects,id'],
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
            'sold_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        // Chacun n'enregistre des ventes que sur ses propres fiches.
        foreach (['customer_id' => Customer::class, 'prospect_id' => Prospect::class, 'campaign_id' => Campaign::class] as $key => $model) {
            if (! empty($data[$key])) {
                abort_unless($model::whereKey($data[$key])->where('user_id', $user->id)->exists(), 403);
            }
        }

        return (new SaleResource($this->service->record($user, $data)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Sale $sale): SaleResource
    {
        abort_unless($request->user()->canAccessOwnedRecord($sale->user_id), 403);

        return new SaleResource($sale->load(['customer', 'items.product']));
    }

    public function cancel(Request $request, Sale $sale): SaleResource
    {
        abort_unless($sale->user_id === $request->user()->id || $request->user()->canSeeAllData(), 403);

        return new SaleResource($this->service->cancel($sale, $request->user()));
    }
}
