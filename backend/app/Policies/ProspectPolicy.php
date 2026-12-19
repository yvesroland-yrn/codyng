<?php

namespace App\Policies;

use App\Models\Prospect;
use App\Models\User;

class ProspectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('prospects.manage');
    }

    public function view(User $user, Prospect $prospect): bool
    {
        return $user->can('prospects.manage') && $user->canAccessOwnedRecord($prospect->user_id);
    }

    public function create(User $user): bool
    {
        return $user->can('prospects.manage');
    }

    /** Seul le propriétaire (ou un administrateur) modifie une fiche. */
    public function update(User $user, Prospect $prospect): bool
    {
        return $user->can('prospects.manage')
            && ($prospect->user_id === $user->id || $user->canSeeAllData());
    }

    public function delete(User $user, Prospect $prospect): bool
    {
        return $this->update($user, $prospect);
    }

    public function restore(User $user, Prospect $prospect): bool
    {
        return $this->update($user, $prospect);
    }

    /** Effacement définitif (droit à l'oubli). */
    public function forceDelete(User $user, Prospect $prospect): bool
    {
        return $this->update($user, $prospect);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Prospect $prospect): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
