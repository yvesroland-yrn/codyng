<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Rendez-vous affichés dans l'administration (l'API garde ses propres règles). */
class ProspectReminderPolicy extends PermissionPolicy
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
