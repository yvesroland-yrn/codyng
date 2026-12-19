<?php

namespace App\Http\Resources;

use App\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Campaign */
class CampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'objective' => $this->objective,
            'target_audience' => $this->target_audience,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'status' => EnumValue::of($this->status),
            'target_conversions' => $this->target_conversions,
            'products' => ProductResource::collection($this->whenLoaded('products')),
            'prospects_count' => $this->whenCounted('prospects'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
