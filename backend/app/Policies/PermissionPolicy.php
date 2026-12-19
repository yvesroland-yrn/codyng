<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Base des policies de l'administration : chaque méthode est définie
 * (mode strict de Filament) et repose sur les permissions spatie.
 *
 * - $viewPermissions : au moins une de ces permissions pour consulter ;
 * - $managePermission : permission pour créer / modifier / supprimer
 *   (null = ressource en lecture seule) ;
 * - scoped() : restriction par enregistrement (cloisonnement).
 *
 * Le super administrateur passe toujours (Gate::before).
 */
abstract class PermissionPolicy
{
    /** @var list<string> */
    protected array $viewPermissions = [];

    protected ?string $managePermission = null;

    protected function canAnyOf(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    protected function scoped(User $user, Model $record): bool
    {
        return true;
    }

    protected function canManage(User $user): bool
    {
        return $this->managePermission !== null && $user->can($this->managePermission);
    }

    public function viewAny(User $user): bool
    {
        return $this->canAnyOf($user, $this->viewPermissions) || $this->canManage($user);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user) && $this->scoped($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->canManage($user) && $this->scoped($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->update($user, $record);
    }

    public function deleteAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function restore(User $user, Model $record): bool
    {
        return $this->update($user, $record);
    }

    public function restoreAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Model $record): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
