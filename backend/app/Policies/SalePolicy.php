<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Ventes : consultation des ventes de l'équipe (lecture seule dans l'administration). */
class SalePolicy extends PermissionPolicy
{
    protected array $viewPermissions = ['reports.view_team', 'reports.view_global'];

    protected function scoped(User $user, Model $record): bool
    {
        return $user->canAccessOwnedRecord($record->user_id);
    }
}
