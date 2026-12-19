<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCategoryResource;
use App\Models\ProductCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductCategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ProductCategoryResource::collection(
            ProductCategory::withCount('products')->orderBy('sort_order')->orderBy('name')->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('catalog.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:product_categories,name'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $category = ProductCategory::create([...$data, 'slug' => Str::slug($data['name'])]);

        return (new ProductCategoryResource($category))->response()->setStatusCode(201);
    }

    public function update(Request $request, ProductCategory $category): ProductCategoryResource
    {
        abort_unless($request->user()->can('catalog.manage'), 403);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('product_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $category->fill($data);
        if ($category->isDirty('name')) {
            $category->slug = Str::slug($category->name);
        }
        $category->save();

        return new ProductCategoryResource($category);
    }

    public function destroy(Request $request, ProductCategory $category): JsonResponse
    {
        abort_unless($request->user()->can('catalog.manage'), 403);
        if ($category->products()->exists()) {
            return response()->json(['message' => 'Cette catégorie contient encore des produits.'], 422);
        }
        $category->delete();

        return response()->json(['message' => 'Catégorie supprimée.']);
    }
}
