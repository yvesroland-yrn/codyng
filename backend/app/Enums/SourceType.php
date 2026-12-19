<?php

namespace App\Enums;

/**
 * Origine d'un prospect.
 */
enum SourceType: string
{
    case Manual = 'manual';
    case Import = 'import';
    case Form = 'form';
    case Campaign = 'campaign';
    case Referral = 'referral';
    case Public = 'public';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::Manual => "Saisie manuelle",
            self::Import => "Import Excel/CSV",
            self::Form => "Formulaire",
            self::Campaign => "Campagne publicitaire",
            self::Referral => "Recommandation",
            self::Public => "Source publique autorisée",
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
