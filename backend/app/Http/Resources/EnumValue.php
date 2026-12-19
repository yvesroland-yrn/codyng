<?php

namespace App\Http\Resources;

/**
 * Sérialise un enum en {value, label} pour que l'application affiche
 * le libellé français sans dupliquer les traductions.
 */
final class EnumValue
{
    public static function of(?\BackedEnum $enum): ?array
    {
        if ($enum === null) {
            return null;
        }

        return [
            'value' => $enum->value,
            'label' => method_exists($enum, 'label') ? $enum->label() : $enum->value,
        ];
    }
}
