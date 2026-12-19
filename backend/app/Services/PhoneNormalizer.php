<?php

namespace App\Services;

use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Normalise les numéros au format international E.164.
 * Par défaut, un numéro sans indicatif est considéré ivoirien (+225).
 */
class PhoneNormalizer
{
    public function normalize(?string $phone, string $country = 'CI'): ?string
    {
        if (blank($phone)) {
            return null;
        }

        try {
            $number = new PhoneNumber($phone, $country ?: 'CI');
            if ($number->isValid()) {
                return $number->formatE164();
            }
        } catch (Throwable) {
            // Numéro inexploitable : on retombe sur un nettoyage simple.
        }

        $digits = preg_replace('/\D+/', '', $phone);

        return $digits === '' ? null : '+'.ltrim($digits, '0');
    }

    /** Numéro au format attendu par wa.me (chiffres seulement, sans +). */
    public function forWhatsApp(?string $phone, string $country = 'CI'): ?string
    {
        $e164 = $this->normalize($phone, $country);

        return $e164 ? ltrim($e164, '+') : null;
    }
}
