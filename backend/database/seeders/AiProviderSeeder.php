<?php

namespace Database\Seeders;

use App\Models\AiProvider;
use Illuminate\Database\Seeder;

/**
 * Fournisseurs IA de base, SANS clé API : l'administrateur saisit la clé
 * dans l'administration (chiffrée en base). Les clés de .env
 * (ANTHROPIC_API_KEY, OPENAI_API_KEY) sont reprises si elles existent.
 * Hors production, un fournisseur « Démonstration » sans coût est ajouté.
 * Prix indicatifs en dollars par million de jetons (vérifier les tarifs en vigueur).
 */
class AiProviderSeeder extends Seeder
{
    public function run(): void
    {
        $anthropicKey = config('services.anthropic.key');
        $openaiKey = config('services.openai.key');

        $this->upsert('Claude (Anthropic)', [
            'driver' => 'anthropic',
            'model' => config('codyng.ai.default_models.anthropic'),
            'input_price_per_mtok' => 4,
            'output_price_per_mtok' => 20,
        ], $anthropicKey);

        $this->upsert('OpenAI', [
            'driver' => 'openai',
            'model' => config('codyng.ai.default_models.openai'),
            'input_price_per_mtok' => 2,
            'output_price_per_mtok' => 10,
        ], $openaiKey);

        if (! app()->isProduction()) {
            AiProvider::firstOrCreate(['name' => 'Démonstration (sans IA)'], [
                'driver' => 'fake',
                'model' => 'demo',
                'is_active' => true,
            ]);
        }

        if (! AiProvider::where('is_default', true)->exists()) {
            $default = AiProvider::active()->whereNot('driver', 'fake')->orderBy('id')->first()
                ?? AiProvider::active()->orderBy('id')->first();
            $default?->update(['is_default' => true]);
        }
    }

    private function upsert(string $name, array $attributes, ?string $key): void
    {
        $provider = AiProvider::firstOrNew(['name' => $name]);
        if (! $provider->exists) {
            $provider->fill($attributes + ['is_active' => filled($key)]);
        }
        if (filled($key) && ! $provider->hasApiKey()) {
            $provider->api_key = $key;
            $provider->is_active = true;
        }
        $provider->save();
    }
}
