<?php

namespace App\Ai\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Erreur côté fournisseur IA, présentée simplement à l'utilisateur. */
class AiException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 502, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'ai_error'], $this->status);
    }
}
