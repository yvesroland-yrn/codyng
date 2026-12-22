<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Commandes clients : suivies par l'équipe, jamais créées ni supprimées à la main. */
class CustomerOrderPolicy extends PermissionPolicy
{
    protected ?string $managePermission = 'inbox.manage';

    protected function scoped(User $user, Model $record): bool
    {
        return $user->canAccessOwnedRecord($record->user_id);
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
