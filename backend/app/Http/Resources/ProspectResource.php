<?php

namespace App\Http\Resources;

use App\Models\Prospect;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Prospect */
class ProspectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'phone' => $this->phone,
            'phone_normalized' => $this->phone_normalized,
            'email' => $this->email,
            'city' => $this->city,
            'country' => $this->country,
            'profession' => $this->profession,
            'interests' => $this->interests ?? [],
            'needs' => $this->needs,
            'stage' => EnumValue::of($this->stage),
            'interest_level' => EnumValue::of($this->interest_level),
            'interest_reason' => $this->interest_reason,
            'interest_evaluated_at' => $this->interest_evaluated_at?->toIso8601String(),
            'consent_status' => EnumValue::of($this->consent_status),
            'do_not_contact' => $this->do_not_contact,
            'is_contactable' => $this->isContactable(),
            'source' => $this->whenLoaded('source', fn () => $this->source ? [
                'id' => $this->source->id,
                'name' => $this->source->name,
                'type' => EnumValue::of($this->source->type),
            ] : null),
            'customer_id' => $this->customer_id,
            'last_contacted_at' => $this->last_contacted_at?->toIso8601String(),
            'next_follow_up_at' => $this->next_follow_up_at?->toIso8601String(),
            'lost_reason' => $this->lost_reason,
            'is_archived' => $this->trashed(),
            'interactions' => ProspectInteractionResource::collection($this->whenLoaded('interactions')),
            'notes' => ProspectNoteResource::collection($this->whenLoaded('notes')),
            'reminders' => ProspectReminderResource::collection($this->whenLoaded('reminders')),
            'campaign_status' => $this->whenPivotLoaded('campaign_prospects', fn () => $this->pivot->status),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
