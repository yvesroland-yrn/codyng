<?php

namespace App\Ai\Agent;

use App\Ai\AiGateway;
use App\Ai\Data\AiRequest;
use App\Ai\Data\ToolCall;
use App\Ai\Prompts\SystemPrompt;
use App\Ai\Tools\AgentTool;
use App\Ai\Tools\ToolRegistry;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Boucle de l'agent : envoie la conversation au modèle, exécute les outils
 * de lecture demandés, transforme les outils d'écriture en actions en attente
 * de confirmation, puis enregistre la réponse finale.
 */
class AgentOrchestrator
{
    /** Nombre de messages texte repris comme mémoire de la conversation. */
    private const HISTORY = 20;

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly ToolRegistry $registry,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return list<AiMessage> messages créés pendant ce tour (réponse + actions proposées)
     */
    public function send(AiConversation $conversation, User $user, string $text): array
    {
        $userMessage = $conversation->messages()->create(['role' => 'user', 'content' => $text]);

        $messages = $this->history($conversation);
        $tools = $this->registry->forUser($user);
        $definitions = array_values(array_map(fn (AgentTool $t) => $t->definition(), $tools));
        $system = SystemPrompt::for($user);

        $created = [];
        $usedTools = [];
        $inTokens = 0;
        $outTokens = 0;
        $maxRounds = max(1, (int) config('codyng.ai.max_tool_rounds', 8));
        $final = null;

        for ($round = 0; $round < $maxRounds; $round++) {
            // Au dernier tour, plus d'outils : le modèle doit conclure.
            $request = new AiRequest($system, $messages, $round === $maxRounds - 1 ? [] : $definitions, feature: 'chat');
            $response = $this->gateway->chat($user, $request);
            $inTokens += $response->inputTokens;
            $outTokens += $response->outputTokens;

            if (! $response->wantsTools()) {
                $final = $response->text;
                break;
            }

            $messages[] = [
                'role' => 'assistant',
                'content' => $response->text,
                'tool_calls' => $response->toolCalls,
                'raw' => $response->raw,
            ];

            foreach ($response->toolCalls as $call) {
                [$result, $isError, $pending] = $this->runTool($user, $tools, $call, $conversation);
                $usedTools[] = ['name' => $call->name, 'error' => $isError];
                if ($pending) {
                    $created[] = $pending;
                }
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $call->id,
                    'name' => $call->name,
                    'content' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'is_error' => $isError,
                ];
            }
        }

        $final = trim((string) $final) !== ''
            ? $final
            : ($created ? 'J\'ai préparé une action : vérifiez-la puis confirmez ou annulez.' : 'Je n\'ai pas pu formuler de réponse. Reformulez votre demande.');

        $answer = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $final,
            'tool_calls' => $usedTools ?: null,
            'input_tokens' => $inTokens,
            'output_tokens' => $outTokens,
        ]);

        $conversation->forceFill([
            'title' => $conversation->title ?: Str::limit($userMessage->content, 80),
            'last_message_at' => now(),
        ])->save();

        return [...$created, $answer];
    }

    /**
     * Exécute une action confirmée par l'utilisateur, éventuellement corrigée.
     */
    public function confirm(AiMessage $message, User $user, ?array $editedInput = null): AiMessage
    {
        $this->assertPending($message);
        $action = $message->pending_action;
        $tool = $this->registry->find($user, $action['tool']);
        if (! $tool) {
            abort(403, 'Vous n\'avez pas le droit d\'effectuer cette action.');
        }

        $input = $tool->validate($editedInput ?? $action['input']);
        if (method_exists($tool, 'precheck') && ($problem = $tool->precheck($user, $input))) {
            throw ValidationException::withMessages(['input' => $problem]);
        }

        try {
            $result = DB::transaction(fn () => $tool->execute($user, $input));
        } catch (Throwable $e) {
            report($e);
            $message->update(['action_status' => 'failed']);

            return $this->note($message, 'L\'action n\'a pas pu être réalisée. Réessayez ou faites-la depuis l\'écran concerné.');
        }

        if (isset($result['error'])) {
            $message->update(['action_status' => 'failed']);

            return $this->note($message, $result['error']);
        }

        $message->update([
            'action_status' => 'confirmed',
            'pending_action' => $action + ['input' => $input, 'result' => $result],
        ]);
        $this->logger->log('ai.action_confirmed', null, ['tool' => $tool->name(), 'result' => $result], $user);

        return $this->note($message, '✅ '.($result['message'] ?? 'Action réalisée.'));
    }

    public function cancel(AiMessage $message, User $user): AiMessage
    {
        $this->assertPending($message);
        $message->update(['action_status' => 'cancelled']);

        return $this->note($message, 'Action annulée, rien n\'a été modifié.');
    }

    /**
     * @param  array<string, AgentTool>  $tools
     * @return array{0: array, 1: bool, 2: ?AiMessage}
     */
    private function runTool(User $user, array $tools, ToolCall $call, AiConversation $conversation): array
    {
        $tool = $tools[$call->name] ?? null;
        if (! $tool) {
            return [['error' => "Outil « {$call->name} » indisponible pour cet utilisateur."], true, null];
        }

        try {
            $input = $tool->validate($call->input);
        } catch (ValidationException $e) {
            return [['error' => 'Paramètres invalides', 'details' => $e->errors()], true, null];
        }

        if (method_exists($tool, 'precheck') && ($problem = $tool->precheck($user, $input))) {
            return [['error' => $problem], true, null];
        }

        if ($tool->requiresConfirmation()) {
            $pending = $conversation->messages()->create([
                'role' => 'assistant',
                'content' => $tool->summarize($user, $input),
                'pending_action' => ['tool' => $tool->name(), 'input' => $input, 'summary' => $tool->summarize($user, $input)],
                'action_status' => 'pending',
            ]);

            return [[
                'statut' => 'en attente de confirmation',
                'action_id' => $pending->id,
                'consigne' => 'En attente de confirmation de l\'utilisateur : l\'action n\'est PAS encore réalisée. Ne la présente pas comme réalisée.',
            ], false, $pending];
        }

        try {
            return [$tool->execute($user, $input), false, null];
        } catch (Throwable $e) {
            report($e);

            return [['error' => 'Erreur pendant l\'exécution de l\'outil.'], true, null];
        }
    }

    /** Historique texte récent de la conversation (sans les cartes d'action). */
    private function history(AiConversation $conversation): array
    {
        return $conversation->messages()
            ->reorder('id', 'desc')
            ->whereIn('role', ['user', 'assistant'])
            ->whereNull('pending_action')
            ->whereNotNull('content')
            ->limit(self::HISTORY)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (AiMessage $m) => ['role' => $m->role, 'content' => $m->content])
            ->pipe(fn ($c) => $this->normalize($c->all()));
    }

    /** Commence par un message utilisateur et fusionne les rôles consécutifs identiques. */
    private function normalize(array $messages): array
    {
        while ($messages && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }
        $out = [];
        foreach ($messages as $m) {
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['role'] === $m['role']) {
                $out[$last]['content'] .= "\n\n".$m['content'];
            } else {
                $out[] = $m;
            }
        }

        return $out;
    }

    private function assertPending(AiMessage $message): void
    {
        if ($message->action_status !== 'pending' || ! $message->pending_action) {
            abort(409, 'Cette action a déjà été traitée.');
        }
    }

    private function note(AiMessage $action, string $text): AiMessage
    {
        $conversation = $action->loadMissing('conversation')->conversation;
        $conversation->forceFill(['last_message_at' => now()])->save();

        return $conversation->messages()->create(['role' => 'assistant', 'content' => $text]);
    }
}
