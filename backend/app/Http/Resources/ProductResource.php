<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin Product */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => new ProductCategoryResource($this->whenLoaded('category')),
            'image_url' => $this->image_path ? Storage::disk(config('codyng.media_disk'))->url($this->image_path) : null,
            'description' => $this->description,
            'composition' => $this->composition,
            'format' => $this->format,
            'price' => $this->price !== null ? (float) $this->price : null,
            'currency' => $this->currency,
            'is_available' => $this->is_available,
            'selling_points' => $this->selling_points ?? [],
            'usage_instructions' => $this->usage_instructions,
            'official_source_url' => $this->official_source_url,
            'last_verified_at' => $this->last_verified_at?->toIso8601String(),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn ($d) => [
                'id' => $d->id,
                'title' => $d->title,
                'type' => $d->type,
                'url' => $d->url ?? ($d->path ? Storage::disk(config('codyng.media_disk'))->url($d->path) : null),
            ])),
        ];
    }
}
