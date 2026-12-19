<?php

namespace App\Filament\Resources\Roles;

use App\Enums\Role as RoleName;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use BackedEnum;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use UnitEnum;

/**
 * Rôles et permissions. Les cinq rôles de CODYNG sont fixes ; on ajuste
 * leurs permissions. Le super administrateur a toujours tout.
 */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $modelLabel = 'rôle';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Rôles et permissions';

    protected static ?int $navigationSort = 2;

    public static function roleLabel(string $name): string
    {
        return RoleName::tryFrom($name)?->label() ?? $name;
    }

    /** Permissions connues, avec leur description française. */
    public static function permissionOptions(): array
    {
        return Permission::query()->orderBy('name')->pluck('name')
            ->mapWithKeys(fn (string $p) => [$p => RolesAndPermissionsSeeder::PERMISSIONS[$p] ?? $p])
            ->all();
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record ? static::roleLabel($record->name) : '';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Permissions')
                ->description('Cochez ce que ce rôle peut faire. Les changements prennent effet immédiatement.')
                ->schema([
                    CheckboxList::make('permission_names')
                        ->hiddenLabel()
                        ->options(fn () => static::permissionOptions())
                        ->descriptions(fn () => collect(static::permissionOptions())->mapWithKeys(fn ($d, $p) => [$p => $p])->all())
                        ->columns(2)
                        ->bulkToggleable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['permissions', 'users']))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Rôle')
                    ->formatStateUsing(fn (string $state) => static::roleLabel($state))
                    ->description(fn (Role $record) => $record->name),
                TextColumn::make('permissions_count')->label('Permissions')
                    ->formatStateUsing(fn (Role $record, $state) => $record->name === RoleName::SuperAdmin->value ? 'Toutes' : $state),
                TextColumn::make('users_count')->label('Utilisateurs'),
            ])
            ->recordActions([
                EditAction::make()->label('Permissions'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
