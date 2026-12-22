<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Vie d'une commande client. « draft » : récapitulatif envoyé au client,
 * qui n'a pas encore dit oui ; elle n'apparaît pas dans l'administration.
 */
enum OrderStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case New = 'new';
    case Confirmed = 'confirmed';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'En attente du client',
            self::New => 'À traiter',
            self::Confirmed => 'Acceptée',
            self::Delivered => 'Livrée et payée',
            self::Cancelled => 'Annulée',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::New => 'warning',
            self::Confirmed => 'info',
            self::Delivered => 'success',
        };
    }
}
