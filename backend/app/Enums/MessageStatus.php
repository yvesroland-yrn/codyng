<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Statut d'un message préparé (jamais envoyé automatiquement).
 */
enum MessageStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Copied = 'copied';
    case OpenedWhatsapp = 'opened_whatsapp';
    case SentConfirmed = 'sent_confirmed';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Copied => 'Copié',
            self::OpenedWhatsapp => 'Ouvert dans WhatsApp',
            self::SentConfirmed => 'Envoi confirmé',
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
