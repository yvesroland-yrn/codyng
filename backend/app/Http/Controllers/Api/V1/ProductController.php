<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'available' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $products = Product::with('category')
            ->search($filters['search'] ?? null)
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('product_category_id', $v))
            ->when($filters['available'] ?? false, fn ($q) => $q->available())
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 50)
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load(['category', 'documents']));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $this->authorize('create', Product::class);
        $product = new Product($request->safe()->except('image'));
        $product->slug = $this->uniqueSlug($product->name);
        $this->storeImage($request, $product);
        $product->last_verified_at = now();
        $product->save();
        $this->logger->log('catalog.product_created', $product);

        return (new ProductResource($product->load('category')))->response()->setStatusCode(201);
    }

    public function update(StoreProductRequest $request, Product $product): ProductResource
    {
        $this->authorize('update', $product);
        $product->fill($request->safe()->except('image'));
        if ($product->isDirty('name')) {
            $product->slug = $this->uniqueSlug($product->name, $product->id);
        }
        $this->storeImage($request, $product);
        $product->last_verified_at = now();
        $product->save();
        $this->logger->log('catalog.product_updated', $product, ['changes' => array_keys($product->getChanges())]);

        return new ProductResource($product->load('category'));
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);
        $product->delete();
        $this->logger->log('catalog.product_deleted', $product);

        return response()->json(['message' => 'Produit retiré du catalogue.']);
    }

    private function storeImage(StoreProductRequest $request, Product $product): void
    {
        if ($request->hasFile('image')) {
            $product->image_path = $request->file('image')->store('products', 'public');
        }
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 2;
        while (Product::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
