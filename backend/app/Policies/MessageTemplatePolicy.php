<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèles de messages partagés (user_id null) gérés dans l'administration
 * avec settings.manage. Les modèles personnels restent dans l'application.
 */
class MessageTemplatePolicy extends PermissionPolicy
{
    protected array $viewPermissions = ['settings.manage'];

    protected ?string $managePermission = 'settings.manage';

    protected function scoped(User $user, Model $record): bool
    {
        return $record->user_id === null;
    }
}
