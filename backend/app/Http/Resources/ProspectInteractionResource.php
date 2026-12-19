<?php

namespace App\Http\Resources;

use App\Models\ProspectInteraction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProspectInteraction */
class ProspectInteractionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prospect_id' => $this->prospect_id,
            'type' => EnumValue::of($this->type),
            'summary' => $this->summary,
            'outcome' => $this->outcome,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'meta' => $this->meta,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
