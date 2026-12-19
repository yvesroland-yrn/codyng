<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Étapes du pipeline commercial (CRM Kanban).
 */
enum ProspectStage: string implements HasLabel
{
    case New = 'new';
    case Identified = 'identified';
    case FirstContact = 'first_contact';
    case Interested = 'interested';
    case Presentation = 'presentation';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Loyal = 'loyal';
    case Lost = 'lost';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouveau prospect',
            self::Identified => 'Prospect identifié',
            self::FirstContact => 'Premier contact effectué',
            self::Interested => 'Intéressé',
            self::Presentation => 'Présentation du produit',
            self::Negotiation => 'Négociation',
            self::Won => 'Vente réalisée',
            self::Loyal => 'Client fidélisé',
            self::Lost => 'Prospect perdu',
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
