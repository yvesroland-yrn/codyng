<?php

namespace App\Http\Resources;

use App\Models\AiProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La clé API n'est jamais renvoyée : seulement l'indication qu'elle existe.
 *
 * @mixin AiProvider
 */
class AiProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = $request->user()?->can('ai.configure');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'driver' => $this->driver,
            'model' => $this->model,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'has_api_key' => $this->hasApiKey(),
            $this->mergeWhen($admin, fn () => [
                'base_url' => $this->base_url,
                'input_price_per_mtok' => (float) $this->input_price_per_mtok,
                'output_price_per_mtok' => (float) $this->output_price_per_mtok,
                'monthly_budget_usd' => $this->monthly_budget_usd !== null ? (float) $this->monthly_budget_usd : null,
            ]),
        ];
    }
}
