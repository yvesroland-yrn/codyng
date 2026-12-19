<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums;
use App\Http\Controllers\Controller;
use App\Models\ProspectSource;
use Illuminate\Http\JsonResponse;

/**
 * Listes de référence pour les formulaires de l'application
 * (étapes, niveaux d'intérêt, sources, tonalités...).
 */
class ReferenceDataController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $map = fn (string $enum) => collect($enum::cases())
            ->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()])->values();

        return response()->json([
            'stages' => $map(Enums\ProspectStage::class),
            'interest_levels' => $map(Enums\InterestLevel::class),
            'consent_statuses' => $map(Enums\ConsentStatus::class),
            'interaction_types' => $map(Enums\InteractionType::class),
            'reminder_types' => $map(Enums\ReminderType::class),
            'message_types' => $map(Enums\MessageType::class),
            'message_tones' => $map(Enums\MessageTone::class),
            'channels' => $map(Enums\Channel::class),
            'campaign_statuses' => $map(Enums\CampaignStatus::class),
            'sources' => ProspectSource::orderBy('name')->get(['id', 'name', 'type']),
        ]);
    }
}
