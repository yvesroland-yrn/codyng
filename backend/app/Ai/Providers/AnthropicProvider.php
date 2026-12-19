<?php

namespace App\Ai\Providers;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Ai\Contracts\AiProviderDriver;
use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResponse;
use App\Ai\Data\ToolCall;
use App\Ai\Exceptions\AiException;
use GuzzleHttp\Client as GuzzleClient;

/**
 * Pilote Claude (SDK PHP officiel anthropic-ai/sdk, API Messages).
 */
class AnthropicProvider implements AiProviderDriver
{
    private Client $client;

    public function __construct(
        #[\SensitiveParameter] string $apiKey,
        private readonly string $model,
        ?string $baseUrl = null,
    ) {
        $this->client = new Client(
            apiKey: $apiKey,
            baseUrl: $baseUrl ?: null,
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 90.0]), 'maxRetries' => 2],
        );
    }

    public function chat(AiRequest $request): AiResponse
    {
        $params = [
            'model' => $this->model,
            'maxTokens' => $request->maxTokens,
            // Prompt système stable et mis en cache (réduit le coût des appels répétés).
            'system' => [['type' => 'text', 'text' => $request->system, 'cacheControl' => ['type' => 'ephemeral']]],
            'messages' => $this->messages($request->messages),
        ];
        if ($request->tools !== []) {
            $params['tools'] = array_map(fn ($t) => [
                'name' => $t['name'],
                'description' => $t['description'],
                'inputSchema' => self::schema($t['parameters']),
            ], $request->tools);
        }

        try {
            $message = $this->client->messages->create(...$params);
        } catch (APIStatusException $e) {
            throw new AiException(self::friendlyError($e->getType()), 502, $e);
        } catch (APIConnectionException $e) {
            throw new AiException('Le service Claude ne répond pas. Réessayez dans un instant.', 504, $e);
        }

        if ($message->stopReason === 'refusal') {
            return new AiResponse(
                text: 'Je ne peux pas répondre à cette demande. Reformulez-la en lien avec votre activité commerciale.',
                inputTokens: $message->usage->inputTokens,
                outputTokens: $message->usage->outputTokens,
                stopReason: 'refusal',
            );
        }

        $text = [];
        $calls = [];
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text[] = $block->text;
            } elseif ($block->type === 'tool_use') {
                $calls[] = new ToolCall($block->id, $block->name, (array) $block->input);
            }
        }

        return new AiResponse(
            text: $text ? trim(implode("\n", $text)) : null,
            toolCalls: $calls,
            inputTokens: $message->usage->inputTokens + (int) $message->usage->cacheReadInputTokens + (int) $message->usage->cacheCreationInputTokens,
            outputTokens: $message->usage->outputTokens,
            stopReason: (string) $message->stopReason,
            raw: $message->content,
        );
    }

    /** Convertit l'historique neutre au format Messages API. */
    private function messages(array $messages): array
    {
        $out = [];
        $pendingResults = [];

        $flush = function () use (&$out, &$pendingResults) {
            if ($pendingResults) {
                $out[] = ['role' => 'user', 'content' => $pendingResults];
                $pendingResults = [];
            }
        };

        foreach ($messages as $m) {
            if ($m['role'] === 'tool') {
                $pendingResults[] = [
                    'type' => 'tool_result',
                    'toolUseID' => $m['tool_call_id'],
                    'content' => $m['content'],
                    'isError' => (bool) ($m['is_error'] ?? false),
                ];

                continue;
            }
            $flush();
            if ($m['role'] === 'assistant') {
                // Contenu d'origine (réflexion + appels d'outils) renvoyé tel quel.
                $out[] = ['role' => 'assistant', 'content' => $m['raw'] ?? (string) $m['content']];
            } else {
                $out[] = ['role' => 'user', 'content' => (string) $m['content']];
            }
        }
        $flush();

        return $out;
    }

    /** Un schéma sans propriétés doit être un objet JSON, pas un tableau. */
    public static function schema(array $schema): array
    {
        if (empty($schema['properties'])) {
            $schema['properties'] = new \stdClass;
        }

        return $schema;
    }

    public static function friendlyError(?string $type): string
    {
        return match ($type) {
            'authentication_error', 'permission_error' => 'La clé API Claude est invalide. Vérifiez la configuration dans l\'administration.',
            'rate_limit_error' => 'Trop de demandes envoyées à Claude. Réessayez dans une minute.',
            'overloaded_error' => 'Claude est momentanément surchargé. Réessayez dans un instant.',
            'billing_error' => 'Le crédit du compte Claude est épuisé.',
            default => 'Le service Claude a renvoyé une erreur. Réessayez plus tard.',
        };
    }
}
