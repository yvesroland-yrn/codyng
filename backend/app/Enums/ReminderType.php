<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Type de relance ou de rendez-vous.
 */
enum ReminderType: string implements HasLabel
{
    case FollowUp = 'follow_up';
    case Call = 'call';
    case Meeting = 'meeting';
    case Presentation = 'presentation';
    case Other = 'other';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::FollowUp => 'Relance',
            self::Call => 'Appel',
            self::Meeting => 'Rendez-vous',
            self::Presentation => 'Présentation',
            self::Other => 'Autre',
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
