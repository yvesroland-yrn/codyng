<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\Role;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $user */
        $user = $this->getRecord();
        $data['role'] = $user->roles->first()?->name;

        return $data;
    }

    /** @param  User  $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $isSelf = $record->is(auth()->user());
        $role = $isSelf ? $record->roles->first()?->name : ($data['role'] ?? null);
        unset($data['role']);
        if ($isSelf) {
            $data['is_active'] = true; // on ne se désactive pas soi-même
        }
        if (! $isSelf && ! array_key_exists($role, UserResource::assignableRoles())) {
            throw ValidationException::withMessages(['data.role' => 'Ce rôle ne peut pas être attribué.']);
        }
        if (! in_array($role, [Role::SalesRep->value, Role::User->value], true)) {
            $data['manager_id'] = null;
        }

        DB::transaction(function () use ($record, $data, $role) {
            $passwordChanged = filled($data['password'] ?? null);
            $record->update($data);
            $record->syncRoles([$role]);
            if (! $record->is_active || $passwordChanged) {
                $record->tokens()->delete(); // déconnecte l'application mobile
            }
            app(ActivityLogger::class)->log('user.updated', $record, [
                'fields' => array_values(array_diff(array_keys($record->getChanges()), ['password', 'updated_at', 'remember_token'])),
                'role' => $role,
                'password_changed' => $passwordChanged,
            ]);
        });

        return $record;
    }
}
