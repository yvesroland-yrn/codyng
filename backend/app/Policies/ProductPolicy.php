<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Product $product): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('catalog.manage');
    }

    public function update(User $user, Product $product): bool
    {
        return $user->can('catalog.manage');
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->can('catalog.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('catalog.manage');
    }

    public function restore(User $user, Product $product): bool
    {
        return $user->can('catalog.manage');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('catalog.manage');
    }

    /** Les produits liés à des ventes ne sont jamais effacés définitivement. */
    public function forceDelete(User $user, Product $product): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Product $product): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
