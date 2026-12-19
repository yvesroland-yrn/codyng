<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Rôles applicatifs (spatie/laravel-permission).
 */
enum Role: string implements HasLabel
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case SalesManager = 'sales_manager';
    case SalesRep = 'sales_rep';
    case User = 'user';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super administrateur',
            self::Admin => 'Administrateur',
            self::SalesManager => 'Responsable commercial',
            self::SalesRep => 'Commercial',
            self::User => 'Utilisateur',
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
