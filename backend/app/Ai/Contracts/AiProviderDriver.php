<?php

namespace App\Ai\Contracts;

use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResponse;

/**
 * Un pilote par famille d'API (Anthropic, OpenAI, compatible OpenAI, Fake).
 * Les pilotes lèvent App\Ai\Exceptions\AiException en cas d'échec.
 */
interface AiProviderDriver
{
    public function chat(AiRequest $request): AiResponse;
}
