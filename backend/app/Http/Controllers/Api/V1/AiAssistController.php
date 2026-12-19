<?php

namespace App\Http\Controllers\Api\V1;

use App\Ai\AiAssistant;
use App\Ai\UsageGuard;
use App\Enums\MessageTone;
use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Http\Resources\AiProviderResource;
use App\Http\Resources\MessageResource;
use App\Models\AiProvider;
use App\Models\Prospect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Fonctions IA ponctuelles et préférences IA de l'utilisateur.
 */
class AiAssistController extends Controller
{
    public function __construct(private readonly AiAssistant $assistant) {}

    public function generateMessage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'prospect_id' => ['nullable', 'integer'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'type' => ['required', Rule::in(MessageType::values())],
            'tone' => ['required', Rule::in(MessageTone::values())],
            'context' => ['nullable', 'string', 'max:1000'],
            'save' => ['nullable', 'boolean'],
        ]);

        $result = $this->assistant->generateMessage($request->user(), $data);

        return response()->json([
            'body' => $result['body'],
            'compliance_warnings' => $result['compliance_warnings'],
            'message' => $result['message'] ? new MessageResource($result['message']) : null,
        ], 201);
    }

    public function qualify(Request $request, Prospect $prospect): JsonResponse
    {
        $this->authorize('view', $prospect);

        return response()->json(['data' => $this->assistant->qualify($request->user(), $prospect)]);
    }

    public function recommend(Request $request): JsonResponse
    {
        $data = $request->validate([
            'needs' => ['required', 'string', 'max:1000'],
            'prospect_id' => ['nullable', 'integer'],
        ]);
        $prospect = ! empty($data['prospect_id'])
            ? Prospect::visibleTo($request->user())->findOrFail($data['prospect_id'])
            : null;

        return response()->json(['data' => $this->assistant->recommend($request->user(), $data['needs'], $prospect)]);
    }

    /** Fournisseurs actifs que l'utilisateur peut choisir dans ses paramètres. */
    public function providers(Request $request): JsonResponse
    {
        return response()->json([
            'data' => AiProviderResource::collection(AiProvider::active()->orderByDesc('is_default')->orderBy('name')->get()),
            'selected_id' => $request->user()->ai_provider_id,
        ]);
    }

    public function selectProvider(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ai_provider_id' => ['nullable', 'integer', Rule::exists('ai_providers', 'id')->where('is_active', true)],
        ]);
        $request->user()->forceFill(['ai_provider_id' => $data['ai_provider_id'] ?? null])->save();

        return response()->json(['selected_id' => $request->user()->ai_provider_id]);
    }

    public function usage(Request $request, UsageGuard $guard): JsonResponse
    {
        return response()->json(['data' => $guard->summary($request->user())]);
    }
}
