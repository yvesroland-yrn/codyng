<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\Role;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = $data['role'] ?? null;
        unset($data['role']);
        if (! array_key_exists($role, UserResource::assignableRoles())) {
            throw ValidationException::withMessages(['data.role' => 'Ce rôle ne peut pas être attribué.']);
        }
        if (! in_array($role, [Role::SalesRep->value, Role::User->value], true)) {
            $data['manager_id'] = null;
        }

        return DB::transaction(function () use ($data, $role) {
            /** @var User $user */
            $user = User::create($data);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->syncRoles([$role]);
            app(ActivityLogger::class)->log('user.created', $user, ['email' => $user->email, 'role' => $role]);

            return $user;
        });
    }
}
