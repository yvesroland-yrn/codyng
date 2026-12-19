<?php

namespace App\Services;

use App\Models\Prospect;
use Illuminate\Validation\ValidationException;

/**
 * Construit les liens « click to chat » wa.me. L'application ouvre
 * WhatsApp avec le message prérempli ; c'est l'utilisateur qui appuie
 * sur Envoyer. Aucun envoi automatique.
 */
class WhatsAppLinkBuilder
{
    public function __construct(private readonly PhoneNormalizer $phones) {}

    public function forProspect(Prospect $prospect, ?string $text = null): string
    {
        if (! $prospect->isContactable()) {
            throw ValidationException::withMessages([
                'prospect' => 'Ce prospect a demandé à ne plus être contacté.',
            ]);
        }

        $number = $this->phones->forWhatsApp($prospect->phone_normalized ?? $prospect->phone, $prospect->country ?? 'CI');
        if (! $number) {
            throw ValidationException::withMessages(['phone' => 'Ce prospect n\'a pas de numéro de téléphone valide.']);
        }

        return 'https://wa.me/'.$number.($text ? '?text='.rawurlencode($text) : '');
    }
}
