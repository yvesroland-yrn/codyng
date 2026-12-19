<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Message */
class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prospect_id' => $this->prospect_id,
            'campaign_id' => $this->campaign_id,
            'product_id' => $this->product_id,
            'type' => EnumValue::of($this->type),
            'tone' => EnumValue::of($this->tone),
            'channel' => EnumValue::of($this->channel),
            'body' => $this->body,
            'generated_by_ai' => $this->generated_by_ai,
            'status' => EnumValue::of($this->status),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
