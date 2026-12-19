<?php

namespace App\Ai\Data;

final class AiResponse
{
    /**
     * @param  list<ToolCall>  $toolCalls
     */
    public function __construct(
        public readonly ?string $text,
        public readonly array $toolCalls = [],
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly string $stopReason = 'end_turn',
        public readonly mixed $raw = null,
    ) {}

    public function wantsTools(): bool
    {
        return $this->toolCalls !== [];
    }
}
