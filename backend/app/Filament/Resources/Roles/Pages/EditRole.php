<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Services\ActivityLogger;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    public function getTitle(): string
    {
        return 'Permissions : '.RoleResource::roleLabel($this->getRecord()->name);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ['permission_names' => $this->getRecord()->permissions->pluck('name')->all()];
    }

    /** @param  Role  $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $wanted = array_values(array_intersect($data['permission_names'] ?? [], array_keys(RoleResource::permissionOptions())));
        $before = $record->permissions->pluck('name')->all();

        DB::transaction(fn () => $record->syncPermissions($wanted));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        app(ActivityLogger::class)->log('role.permissions_updated', $record, [
            'role' => $record->name,
            'added' => array_values(array_diff($wanted, $before)),
            'removed' => array_values(array_diff($before, $wanted)),
        ]);

        return $record;
    }
}
