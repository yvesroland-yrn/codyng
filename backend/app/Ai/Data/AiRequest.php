<?php

namespace App\Ai\Data;

/**
 * Requête neutre envoyée à un fournisseur.
 *
 * Format des messages :
 *  - ['role' => 'user', 'content' => string]
 *  - ['role' => 'assistant', 'content' => ?string, 'tool_calls' => list<ToolCall>, 'raw' => mixed]
 *  - ['role' => 'tool', 'tool_call_id' => string, 'name' => string, 'content' => string, 'is_error' => bool]
 *
 * "raw" conserve, pendant une même requête HTTP, le contenu exact renvoyé par
 * le fournisseur (blocs de réflexion compris) pour le lui renvoyer tel quel.
 */
final class AiRequest
{
    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array{name: string, description: string, parameters: array}>  $tools
     */
    public function __construct(
        public readonly string $system,
        public readonly array $messages,
        public readonly array $tools = [],
        public readonly int $maxTokens = 16000,
        public readonly string $feature = 'chat',
    ) {}
}
