<?php

namespace App\Http\Controllers\Api\V1;

use App\Ai\Agent\AgentOrchestrator;
use App\Http\Controllers\Controller;
use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Conversations avec l'agent Codyng IA. Chaque conversation est privée :
 * seul son auteur peut la lire (même un administrateur n'y a pas accès).
 */
class AgentController extends Controller
{
    public function __construct(private readonly AgentOrchestrator $agent) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return AiConversationResource::collection(
            AiConversation::ownedBy($request->user())
                ->orderByDesc('last_message_at')->orderByDesc('id')
                ->paginate(20)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:4000']]);
        $conversation = AiConversation::create(['user_id' => $request->user()->id]);

        $created = filled($data['message'] ?? null)
            ? $this->agent->send($conversation, $request->user(), $data['message'])
            : [];

        return response()->json([
            'data' => new AiConversationResource($conversation->refresh()),
            'messages' => AiMessageResource::collection($created),
        ], 201);
    }

    public function show(Request $request, int $conversation): AiConversationResource
    {
        $conv = $this->find($request, $conversation)->load('messages');

        return new AiConversationResource($conv);
    }

    public function destroy(Request $request, int $conversation): Response
    {
        $this->find($request, $conversation)->delete();

        return response()->noContent();
    }

    public function send(Request $request, int $conversation): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:4000']]);
        $conv = $this->find($request, $conversation);

        $created = $this->agent->send($conv, $request->user(), $data['message']);

        return response()->json(['data' => AiMessageResource::collection($created)], 201);
    }

    public function confirm(Request $request, int $message): JsonResponse
    {
        $data = $request->validate(['input' => ['nullable', 'array']]);
        $action = $this->findAction($request, $message);

        $note = $this->agent->confirm($action, $request->user(), $data['input'] ?? null);

        return response()->json([
            'action' => new AiMessageResource($action->refresh()),
            'message' => new AiMessageResource($note),
        ]);
    }

    public function cancel(Request $request, int $message): JsonResponse
    {
        $action = $this->findAction($request, $message);
        $note = $this->agent->cancel($action, $request->user());

        return response()->json([
            'action' => new AiMessageResource($action->refresh()),
            'message' => new AiMessageResource($note),
        ]);
    }

    private function find(Request $request, int $id): AiConversation
    {
        return AiConversation::ownedBy($request->user())->findOrFail($id);
    }

    private function findAction(Request $request, int $id): AiMessage
    {
        return AiMessage::whereKey($id)
            ->whereNotNull('pending_action')
            ->whereHas('conversation', fn ($q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();
    }
}
