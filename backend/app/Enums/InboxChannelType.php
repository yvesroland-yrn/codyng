<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Canaux par lesquels les clients écrivent à l'entreprise.
 */
enum InboxChannelType: string implements HasColor, HasLabel
{
    case Telegram = 'telegram';
    case Whatsapp = 'whatsapp';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Telegram => 'Telegram',
            self::Whatsapp => 'WhatsApp',
            self::Email => 'E-mail',
        };
    }

    /** L'agent peut-il répondre seul ? L'e-mail est seulement regroupé, avec réponse manuelle. */
    public function supportsAutoReply(): bool
    {
        return $this !== self::Email;
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Telegram => 'info',
            self::Whatsapp => 'success',
            self::Email => 'gray',
        };
    }
}
