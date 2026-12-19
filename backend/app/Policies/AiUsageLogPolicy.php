<?php

namespace App\Policies;

/** Consommation IA : lecture seule (journaux ou configuration IA). */
class AiUsageLogPolicy extends PermissionPolicy
{
    protected array $viewPermissions = ['logs.view', 'ai.configure'];
}
