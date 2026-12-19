<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\AiProviderDriver;
use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResponse;
use App\Ai\Data\ToolCall;
use App\Ai\Exceptions\AiException;
use GuzzleHttp\Client as GuzzleClient;
use OpenAI;
use OpenAI\Client;
use Throwable;

/**
 * Pilote OpenAI et API compatibles OpenAI (Chat Completions avec outils).
 */
class OpenAiProvider implements AiProviderDriver
{
    private Client $client;

    public function __construct(
        #[\SensitiveParameter] string $apiKey,
        private readonly string $model,
        ?string $baseUrl = null,
        private readonly bool $compatible = false,
    ) {
        $factory = OpenAI::factory()->withApiKey($apiKey)->withHttpClient(new GuzzleClient(['timeout' => 90.0]));
        if ($baseUrl) {
            $factory = $factory->withBaseUri($baseUrl);
        }
        $this->client = $factory->make();
    }

    public function chat(AiRequest $request): AiResponse
    {
        $params = [
            'model' => $this->model,
            'messages' => $this->messages($request),
            // Les API compatibles utilisent souvent encore max_tokens.
            ($this->compatible ? 'max_tokens' : 'max_completion_tokens') => $request->maxTokens,
        ];
        if ($request->tools !== []) {
            $params['tools'] = array_map(fn ($t) => [
                'type' => 'function',
                'function' => [
                    'name' => $t['name'],
                    'description' => $t['description'],
                    'parameters' => AnthropicProvider::schema($t['parameters']),
                ],
            ], $request->tools);
        }

        try {
            $response = $this->client->chat()->create($params);
        } catch (Throwable $e) {
            report($e);
            throw new AiException('Le service OpenAI a renvoyé une erreur. Vérifiez la clé API ou réessayez plus tard.', 502, $e);
        }

        $choice = $response->choices[0];
        $calls = [];
        foreach ($choice->message->toolCalls as $call) {
            $calls[] = new ToolCall($call->id, $call->function->name, json_decode($call->function->arguments ?: '{}', true) ?: []);
        }

        return new AiResponse(
            text: $choice->message->content !== null ? trim($choice->message->content) : null,
            toolCalls: $calls,
            inputTokens: (int) ($response->usage?->promptTokens ?? 0),
            outputTokens: (int) ($response->usage?->completionTokens ?? 0),
            stopReason: (string) $choice->finishReason,
        );
    }

    private function messages(AiRequest $request): array
    {
        $out = [['role' => 'system', 'content' => $request->system]];
        foreach ($request->messages as $m) {
            $out[] = match ($m['role']) {
                'tool' => ['role' => 'tool', 'tool_call_id' => $m['tool_call_id'], 'content' => $m['content']],
                'assistant' => array_filter([
                    'role' => 'assistant',
                    'content' => $m['content'] ?? null,
                    'tool_calls' => array_map(fn (ToolCall $c) => [
                        'id' => $c->id,
                        'type' => 'function',
                        'function' => ['name' => $c->name, 'arguments' => json_encode($c->input ?: new \stdClass)],
                    ], $m['tool_calls'] ?? []) ?: null,
                ], fn ($v) => $v !== null),
                default => ['role' => 'user', 'content' => (string) $m['content']],
            };
        }

        return $out;
    }
}
