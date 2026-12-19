<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Tonalités disponibles pour le générateur.
 */
enum MessageTone: string implements HasLabel
{
    case Professional = 'professional';
    case Friendly = 'friendly';
    case Persuasive = 'persuasive';
    case Elegant = 'elegant';
    case Direct = 'direct';
    case Natural = 'natural';
    case Commercial = 'commercial';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::Professional => 'Professionnel',
            self::Friendly => 'Amical',
            self::Persuasive => 'Persuasif',
            self::Elegant => 'Élégant',
            self::Direct => 'Direct',
            self::Natural => 'Naturel',
            self::Commercial => 'Commercial',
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
