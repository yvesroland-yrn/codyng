<?php

namespace App\Policies;

/** Journal d'audit : lecture seule, jamais modifiable ni supprimable. */
class ActivityLogPolicy extends PermissionPolicy
{
    protected array $viewPermissions = ['logs.view'];
}
