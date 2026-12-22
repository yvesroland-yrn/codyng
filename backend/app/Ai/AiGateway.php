<?php

namespace App\Ai;

use App\Ai\Contracts\AiProviderDriver;
use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResponse;
use App\Ai\Exceptions\AiException;
use App\Ai\Providers\AnthropicProvider;
use App\Ai\Providers\FakeProvider;
use App\Ai\Providers\OpenAiProvider;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\User;
use Throwable;

/**
 * Point d'entrée unique vers les fournisseurs IA : choisit le fournisseur
 * de l'utilisateur, vérifie les quotas, appelle le modèle et journalise
 * jetons, coût et durée. Les écrans Flutter n'appellent jamais l'IA directement.
 */
class AiGateway
{
    public function __construct(private readonly UsageGuard $guard) {}

    /** Fournisseur actif de l'utilisateur, sinon celui par défaut. */
    public function providerFor(User $user): AiProvider
    {
        $provider = $user->ai_provider_id
            ? AiProvider::active()->find($user->ai_provider_id)
            : null;

        $provider ??= AiProvider::active()->where('is_default', true)->first()
            ?? AiProvider::active()->orderBy('id')->first();

        if (! $provider) {
            throw new AiException('Aucun fournisseur IA n\'est configuré. Demandez à l\'administrateur d\'en activer un.', 503);
        }

        return $provider;
    }

    public function driver(AiProvider $provider): AiProviderDriver
    {
        if ($provider->driver !== 'fake' && ! $provider->hasApiKey()) {
            throw new AiException("Le fournisseur « {$provider->name} » n'a pas de clé API.", 503);
        }

        return match ($provider->driver) {
            'anthropic' => new AnthropicProvider($provider->api_key, $provider->model, $provider->base_url),
            'openai' => new OpenAiProvider($provider->api_key, $provider->model, $provider->base_url),
            'openai_compatible' => new OpenAiProvider($provider->api_key, $provider->model, $provider->base_url, compatible: true),
            'fake' => new FakeProvider,
            default => throw new AiException("Pilote IA inconnu : {$provider->driver}", 500),
        };
    }

    /**
     * Appelle le modèle pour le compte d'un utilisateur.
     *
     * @throws AiException|Exceptions\AiQuotaExceededException
     */
    public function chat(User $user, AiRequest $request, ?AiProvider $provider = null): AiResponse
    {
        $provider ??= $this->providerFor($user);
        $this->guard->assertCanUse($user, $provider, $request->feature);

        $started = microtime(true);
        try {
            $response = $this->driver($provider)->chat($request);
        } catch (Throwable $e) {
            $this->log($user, $provider, $request->feature, 0, 0, $started, 'error', $e->getMessage());
            throw $e instanceof AiException ? $e : new AiException('Erreur inattendue du service IA.', 502, $e);
        }

        $this->log($user, $provider, $request->feature, $response->inputTokens, $response->outputTokens, $started, 'success');

        return $response;
    }

    private function log(User $user, AiProvider $provider, string $feature, int $in, int $out, float $started, string $status, ?string $error = null): void
    {
        AiUsageLog::create([
            'user_id' => $user->id,
            'ai_provider_id' => $provider->id,
            'feature' => $feature,
            'model' => $provider->model,
            'input_tokens' => $in,
            'output_tokens' => $out,
            'cost_usd' => $provider->costFor($in, $out),
            'latency_ms' => (int) ((microtime(true) - $started) * 1000),
            'status' => $status,
            'error' => $error ? mb_substr($error, 0, 500) : null,
        ]);
    }
}
