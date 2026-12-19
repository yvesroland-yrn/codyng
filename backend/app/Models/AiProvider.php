<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fournisseur IA configurable par l'administrateur.
 * La clé API est chiffrée en base et masquée dans toute sérialisation.
 */
class AiProvider extends Model
{
    protected $fillable = [
        'name', 'driver', 'model', 'base_url', 'api_key', 'is_active', 'is_default',
        'input_price_per_mtok', 'output_price_per_mtok', 'monthly_budget_usd',
    ];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'input_price_per_mtok' => 'decimal:4',
            'output_price_per_mtok' => 'decimal:4',
            'monthly_budget_usd' => 'decimal:2',
        ];
    }

    /** Un seul fournisseur par défaut à la fois. */
    protected static function booted(): void
    {
        static::saved(function (AiProvider $provider) {
            if ($provider->is_default) {
                static::whereKeyNot($provider->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    public function usageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function hasApiKey(): bool
    {
        return filled($this->api_key);
    }

    /** Coût en dollars d'un appel, à partir des prix par million de jetons. */
    public function costFor(int $inputTokens, int $outputTokens): float
    {
        return round(
            $inputTokens / 1_000_000 * (float) $this->input_price_per_mtok
            + $outputTokens / 1_000_000 * (float) $this->output_price_per_mtok,
            6
        );
    }
}
