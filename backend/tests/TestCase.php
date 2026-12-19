<?php

namespace Tests;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    /** Rôles et données de référence pour chaque test qui utilise la base. */
    protected function seedReference(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, ReferenceDataSeeder::class]);
    }

    protected function makeUser(Role $role = Role::User, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role->value);

        return $user;
    }

    protected function actingAsRole(Role $role = Role::User, array $attributes = []): User
    {
        $user = $this->makeUser($role, $attributes);
        Sanctum::actingAs($user);

        return $user;
    }
}
