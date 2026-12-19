<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Type d'interaction commerciale.
 */
enum InteractionType: string implements HasLabel
{
    case Call = 'call';
    case Whatsapp = 'whatsapp';
    case Email = 'email';
    case Sms = 'sms';
    case Meeting = 'meeting';
    case StageChange = 'stage_change';
    case MessagePrepared = 'message_prepared';
    case Other = 'other';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::Call => 'Appel',
            self::Whatsapp => 'WhatsApp',
            self::Email => 'E-mail',
            self::Sms => 'SMS',
            self::Meeting => 'Rendez-vous',
            self::StageChange => "Changement d'étape",
            self::MessagePrepared => 'Message préparé',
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
