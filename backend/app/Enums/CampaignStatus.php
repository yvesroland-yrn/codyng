<?php

namespace App\Enums;

/**
 * Statut d'une campagne.
 */
enum CampaignStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::Draft => "Brouillon",
            self::Active => "Active",
            self::Paused => "En pause",
            self::Completed => "Terminée",
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
