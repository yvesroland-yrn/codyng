<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PrivacyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrivacyController extends Controller
{
    public function __construct(private readonly PrivacyService $privacy) {}

    public function export(Request $request): JsonResponse
    {
        return response()->json($this->privacy->export($request->user()))
            ->header('Content-Disposition', 'attachment; filename="codyng-export.json"');
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'current_password:sanctum'],
            'confirm' => ['required', 'accepted'],
        ]);
        $this->privacy->deleteAccount($request->user());

        return response()->json(['message' => 'Votre compte et vos données ont été supprimés.']);
    }
}
