<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Niveau d'intérêt d'un prospect (qualification).
 */
enum InterestLevel: string implements HasLabel
{
    case VeryInterested = 'very_interested';
    case Interested = 'interested';
    case ToConvince = 'to_convince';
    case ToRecontact = 'to_recontact';
    case NotInterested = 'not_interested';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::VeryInterested => 'Très intéressé',
            self::Interested => 'Intéressé',
            self::ToConvince => 'À convaincre',
            self::ToRecontact => 'À recontacter',
            self::NotInterested => 'Non intéressé',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Libellé utilisé par l'administration web (Filament). */
    public function getLabel(): string
    {
        return $this->label();
    }
}
