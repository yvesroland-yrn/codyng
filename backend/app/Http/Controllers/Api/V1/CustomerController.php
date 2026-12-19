<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\SaleResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('sales.manage'), 403);
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        return CustomerResource::collection(
            Customer::visibleTo($request->user())
                ->withCount('sales')
                ->withSum(['sales as total_spent' => fn ($q) => $q->where('status', 'confirmed')], 'total_amount')
                ->when($search, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
                ->latest()
                ->paginate(30)
        );
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('sales.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email'],
            'city' => ['nullable', 'string', 'max:120'],
        ]);

        $customer = Customer::create([...$data, 'user_id' => $request->user()->id]);

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }

    public function show(Request $request, Customer $customer): JsonResponse
    {
        abort_unless($request->user()->canAccessOwnedRecord($customer->user_id), 403);
        $sales = $customer->sales()->with('items.product')->latest('sold_at')->limit(50)->get();

        return response()->json([
            'data' => new CustomerResource($customer->loadCount('sales')),
            'sales' => SaleResource::collection($sales),
        ]);
    }

    public function update(Request $request, Customer $customer): CustomerResource
    {
        abort_unless($customer->user_id === $request->user()->id || $request->user()->canSeeAllData(), 403);
        $customer->update($request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]));

        return new CustomerResource($customer);
    }
}
