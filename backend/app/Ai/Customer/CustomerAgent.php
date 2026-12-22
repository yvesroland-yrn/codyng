<?php

namespace App\Ai\Customer;

use App\Ai\AiGateway;
use App\Ai\ComplianceChecker;
use App\Ai\Customer\Tools\CustomerTool;
use App\Ai\Data\AiRequest;
use App\Ai\Data\ToolCall;
use App\Ai\Exceptions\AiException;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Agent qui répond aux clients. Il ne dispose que des outils clients
 * (catalogue, commande, rendez-vous, relais humain), limités à la
 * conversation en cours : il n'a aucun accès aux autres données.
 */
class CustomerAgent
{
    private const HISTORY = 30;

    private const MAX_ROUNDS = 8;

    private const MAX_TOKENS = 8000;

    public const FEATURE = 'customer_agent';

    private const SAFE_REPLY = 'Nos produits sont des produits de bien-être, pas des médicaments. Pour toute question de santé, consultez un professionnel de santé. Un conseiller peut aussi vous répondre ici.';

    /** @var list<class-string<CustomerTool>> */
    private const TOOLS = [
        Tools\SearchProducts::class,
        Tools\PrepareOrder::class,
        Tools\ConfirmOrder::class,
        Tools\ListMyOrders::class,
        Tools\ListAppointmentSlots::class,
        Tools\BookAppointment::class,
        Tools\RequestHuman::class,
    ];

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly ComplianceChecker $compliance,
    ) {}

    /** Réponse à envoyer au client. Les outils peuvent enregistrer une commande ou un rendez-vous. */
    public function reply(InboxConversation $conversation): string
    {
        return $this->run($conversation, readOnly: false);
    }

    /** Brouillon proposé à un conseiller : aucune donnée n'est modifiée. */
    public function suggest(InboxConversation $conversation): string
    {
        return $this->run($conversation, readOnly: true);
    }

    private function run(InboxConversation $conversation, bool $readOnly): string
    {
        $conversation->loadMissing(['user', 'channel']);
        $tools = collect(self::TOOLS)->map(fn ($class) => app($class))
            ->reject(fn (CustomerTool $tool) => $readOnly && $tool->writes())
            ->keyBy(fn (CustomerTool $tool) => $tool->name());
        $system = CustomerPrompt::for($conversation);
        if ($readOnly) {
            $system .= "\n\nTu rédiges ici un brouillon pour un conseiller, qui le relira avant de l'envoyer : écris seulement la réponse au client, sans dire que tu passes la main.";
        }

        $messages = $this->history($conversation);
        if ($messages === []) {
            throw new AiException('Aucun message du client auquel répondre.', 422);
        }

        $text = $this->converse($conversation, $system, $messages, $tools);
        $warnings = $this->compliance->check($text);
        if ($warnings === []) {
            return $text;
        }

        // Une formulation médicale ne part jamais : une seconde chance, puis un texte sûr.
        $messages[] = ['role' => 'assistant', 'content' => $text, 'tool_calls' => []];
        $messages[] = ['role' => 'user', 'content' => '[Consigne interne, pas un message du client] '.implode(' ', $warnings)
            .' Réécris ta dernière réponse au client sans cette formulation et sans nommer de problème de santé. Écris seulement la réponse.'];
        $text = $this->converse($conversation, $system, $messages, collect());

        return $this->compliance->check($text) === [] ? $text : self::SAFE_REPLY;
    }

    private function converse(InboxConversation $conversation, string $system, array $messages, Collection $tools): string
    {
        $definitions = $tools->map(fn (CustomerTool $tool) => $tool->definition())->values()->all();

        for ($round = 1; $round <= self::MAX_ROUNDS; $round++) {
            $response = $this->gateway->chat($conversation->user, new AiRequest(
                $system,
                $messages,
                // Au dernier tour, plus d'outils : le modèle doit conclure.
                $round === self::MAX_ROUNDS ? [] : $definitions,
                self::MAX_TOKENS,
                self::FEATURE,
            ));

            if (! $response->wantsTools()) {
                $text = trim(str_replace(['**', '__'], '', (string) $response->text));
                if ($text === '') {
                    throw new AiException('Réponse vide du modèle.');
                }

                return $text;
            }

            $messages[] = [
                'role' => 'assistant',
                'content' => $response->text,
                'tool_calls' => $response->toolCalls,
                'raw' => $response->raw,
            ];
            foreach ($response->toolCalls as $call) {
                [$result, $isError] = $this->runTool($conversation, $tools->get($call->name), $call);
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $call->id,
                    'name' => $call->name,
                    'content' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'is_error' => $isError,
                ];
            }
        }

        throw new AiException('L\'agent n\'a pas conclu sa réponse.');
    }

    /** @return array{0: array, 1: bool} */
    private function runTool(InboxConversation $conversation, ?CustomerTool $tool, ToolCall $call): array
    {
        if (! $tool) {
            return [['error' => "Outil « {$call->name} » indisponible."], true];
        }

        try {
            return [$tool->execute($conversation, $tool->validate($call->input)), false];
        } catch (ValidationException $e) {
            return [['error' => implode(' ', $e->validator->errors()->all())], true];
        } catch (Throwable $e) {
            report($e);

            return [['error' => 'Action impossible pour le moment. Passe la main à un conseiller.'], true];
        }
    }

    /** Derniers échanges, au format attendu par les fournisseurs (rôles alternés, client en premier). */
    private function history(InboxConversation $conversation): array
    {
        $out = [];
        $messages = $conversation->messages()->where('status', '!=', 'failed')
            ->latest('id')->limit(self::HISTORY)->get()->reverse();
        foreach ($messages as $message) {
            $role = $message->author === InboxMessage::CUSTOMER ? 'user' : 'assistant';
            $last = array_key_last($out);
            if ($last === null && $role === 'assistant') {
                continue;
            }
            if ($last !== null && $out[$last]['role'] === $role) {
                $out[$last]['content'] .= "\n\n".$message->body;
            } else {
                $out[] = ['role' => $role, 'content' => $message->body];
            }
        }
        // Un brouillon demandé après une réponse : on repart du dernier message du client.
        if ($out && end($out)['role'] === 'assistant') {
            $out[] = ['role' => 'user', 'content' => '[Le client n\'a pas encore répondu. Propose un court message de suivi utile.]'];
        }

        return $out;
    }
}
