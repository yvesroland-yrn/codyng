<?php

namespace App\Policies;

use App\Enums\Role as RoleName;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Rôles et permissions (roles.manage). Les cinq rôles sont fixes :
 * on modifie leurs permissions, on n'en crée ni n'en supprime.
 * Le rôle super administrateur garde toujours toutes les permissions.
 */
class RolePolicy extends PermissionPolicy
{
    protected ?string $managePermission = 'roles.manage';

    protected function scoped(User $user, Model $record): bool
    {
        return $record->name !== RoleName::SuperAdmin->value;
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
