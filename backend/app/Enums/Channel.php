<?php

namespace App\Enums;

/**
 * Canaux de communication.
 */
enum Channel: string
{
    case Whatsapp = 'whatsapp';
    case Sms = 'sms';
    case Email = 'email';
    case Facebook = 'facebook';
    case Phone = 'phone';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::Whatsapp => "WhatsApp",
            self::Sms => "SMS",
            self::Email => "E-mail",
            self::Facebook => "Facebook",
            self::Phone => "Appel",
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
