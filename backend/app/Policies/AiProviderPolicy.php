<?php

namespace App\Policies;

/** Fournisseurs IA et clés API : permission ai.configure. */
class AiProviderPolicy extends PermissionPolicy
{
    protected ?string $managePermission = 'ai.configure';
}
