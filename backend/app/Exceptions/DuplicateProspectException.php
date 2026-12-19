<?php

namespace App\Exceptions;

use App\Http\Resources\ProspectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Levée quand un prospect identique (même téléphone ou e-mail) existe déjà.
 * Rendue en HTTP 409 avec la ou les fiches existantes.
 */
class DuplicateProspectException extends RuntimeException
{
    public function __construct(public readonly Collection $existing)
    {
        parent::__construct('Ce contact existe déjà dans votre base.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'duplicate_prospect',
            'duplicates' => ProspectResource::collection($this->existing),
        ], 409);
    }
}
