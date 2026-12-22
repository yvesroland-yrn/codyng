<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Canaux clients et leurs identifiants : permission settings.manage. */
class InboxChannelPolicy extends PermissionPolicy
{
    protected ?string $managePermission = 'settings.manage';

    protected function scoped(User $user, Model $record): bool
    {
        return $user->canAccessOwnedRecord($record->user_id);
    }
}
