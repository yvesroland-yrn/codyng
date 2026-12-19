<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Campagnes : consultation des campagnes de l'équipe (lecture seule dans l'administration). */
class CampaignPolicy extends PermissionPolicy
{
    protected array $viewPermissions = ['prospects.view_team', 'reports.view_team', 'reports.view_global'];

    protected function scoped(User $user, Model $record): bool
    {
        return $user->canAccessOwnedRecord($record->user_id);
    }
}
