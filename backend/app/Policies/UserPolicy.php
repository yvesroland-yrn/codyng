<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Comptes utilisateurs (users.manage).
 * - seul un super administrateur modifie un super administrateur ;
 * - personne ne supprime son propre compte depuis l'administration.
 */
class UserPolicy extends PermissionPolicy
{
    protected ?string $managePermission = 'users.manage';

    protected function scoped(User $user, Model $record): bool
    {
        /** @var User $record */
        return $user->isSuperAdmin() || ! $record->hasRole(Role::SuperAdmin->value);
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->isNot($record) && $this->update($user, $record);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }
}
