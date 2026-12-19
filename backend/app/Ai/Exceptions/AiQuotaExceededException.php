<?php

namespace App\Ai\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class AiQuotaExceededException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'ai_quota_exceeded'], 429);
    }
}
