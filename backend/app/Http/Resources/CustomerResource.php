<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'city' => $this->city,
            'first_purchase_at' => $this->first_purchase_at?->toIso8601String(),
            'sales_count' => $this->whenCounted('sales'),
            'total_spent' => $this->when(isset($this->total_spent), fn () => (float) $this->total_spent),
            'prospect_id' => $this->whenLoaded('prospect', fn () => $this->prospect?->id),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
