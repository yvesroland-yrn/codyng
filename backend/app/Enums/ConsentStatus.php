<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Consentement du prospect à être contacté.
 */
enum ConsentStatus: string implements HasLabel
{
    case Unknown = 'unknown';
    case Granted = 'granted';
    case Refused = 'refused';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Non renseigné',
            self::Granted => 'Accordé',
            self::Refused => 'Refusé',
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
