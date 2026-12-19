<?php

namespace App\Http\Resources;

use App\Models\ProspectReminder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProspectReminder */
class ProspectReminderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prospect_id' => $this->prospect_id,
            'prospect' => $this->whenLoaded('prospect', fn () => [
                'id' => $this->prospect->id,
                'full_name' => $this->prospect->full_name,
                'phone' => $this->prospect->phone,
            ]),
            'due_at' => $this->due_at?->toIso8601String(),
            'type' => EnumValue::of($this->type),
            'note' => $this->note,
            'status' => EnumValue::of($this->status),
            'origin' => $this->origin,
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
