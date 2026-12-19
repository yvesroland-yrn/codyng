<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Ai\AiGateway;
use App\Ai\Data\AiRequest;
use App\Http\Controllers\Controller;
use App\Http\Resources\AiProviderResource;
use App\Models\AiProvider;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Administration des fournisseurs IA (permission ai.configure).
 * Les clés API sont chiffrées en base et jamais renvoyées.
 */
class AiProviderController extends Controller
{
    public const DRIVERS = ['anthropic', 'openai', 'openai_compatible', 'fake'];

    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(): AnonymousResourceCollection
    {
        return AiProviderResource::collection(AiProvider::orderByDesc('is_default')->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $provider = DB::transaction(function () use ($data) {
            $provider = AiProvider::create($data);
            $this->syncDefault($provider);

            return $provider;
        });
        $this->logger->log('ai_provider.created', $provider, ['name' => $provider->name]);

        return (new AiProviderResource($provider))->response()->setStatusCode(201);
    }

    public function update(Request $request, AiProvider $provider): AiProviderResource
    {
        $data = $this->validated($request, $provider);
        // Champ vide = conserver la clé existante ; "remove_api_key" pour l'effacer.
        if (blank($data['api_key'] ?? null)) {
            unset($data['api_key']);
        }
        if ($request->boolean('remove_api_key')) {
            $data['api_key'] = null;
        }

        DB::transaction(function () use ($provider, $data) {
            $provider->update($data);
            $this->syncDefault($provider);
        });
        $this->logger->log('ai_provider.updated', $provider, ['fields' => array_keys(array_diff_key($data, ['api_key' => 1]))]);

        return new AiProviderResource($provider->refresh());
    }

    public function destroy(AiProvider $provider): Response
    {
        $this->logger->log('ai_provider.deleted', $provider, ['name' => $provider->name]);
        $provider->delete();

        return response()->noContent();
    }

    /** Test de connexion : un court appel réel, journalisé comme les autres. */
    public function test(Request $request, AiProvider $provider, AiGateway $gateway): JsonResponse
    {
        try {
            $response = $gateway->chat($request->user(), new AiRequest(
                'Tu es un test de connexion.',
                [['role' => 'user', 'content' => 'Réponds simplement « OK ».']],
                maxTokens: 1000,
                feature: 'connection_test',
            ), $provider);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'reply' => mb_substr((string) $response->text, 0, 200)]);
    }

    private function validated(Request $request, ?AiProvider $provider = null): array
    {
        $required = $provider ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:80', Rule::unique('ai_providers', 'name')->ignore($provider?->id)],
            'driver' => [$required, Rule::in(self::DRIVERS)],
            'model' => [$required, 'string', 'max:120'],
            'base_url' => ['nullable', 'url:https', 'max:255', Rule::requiredIf(fn () => $request->input('driver', $provider?->driver) === 'openai_compatible')],
            'api_key' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'input_price_per_mtok' => ['sometimes', 'numeric', 'min:0'],
            'output_price_per_mtok' => ['sometimes', 'numeric', 'min:0'],
            'monthly_budget_usd' => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    private function syncDefault(AiProvider $provider): void
    {
        if ($provider->is_default) {
            AiProvider::whereKeyNot($provider->id)->where('is_default', true)->update(['is_default' => false]);
        }
    }
}
