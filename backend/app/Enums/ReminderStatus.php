<?php

namespace App\Enums;

/**
 * Statut d'une relance.
 */
enum ReminderStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Cancelled = 'cancelled';
    case Suspended = 'suspended';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => "En attente",
            self::Done => "Effectuée",
            self::Cancelled => "Annulée",
            self::Suspended => "Suspendue",
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
