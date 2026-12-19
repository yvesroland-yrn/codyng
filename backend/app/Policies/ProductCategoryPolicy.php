<?php

namespace App\Policies;

/** Catégories du catalogue : lecture pour l'administration, écriture avec catalog.manage. */
class ProductCategoryPolicy extends PermissionPolicy
{
    protected array $viewPermissions = ['catalog.manage', 'prospects.view_team'];

    protected ?string $managePermission = 'catalog.manage';
}
