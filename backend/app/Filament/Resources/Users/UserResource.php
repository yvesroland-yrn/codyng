<?php

namespace App\Filament\Resources\Users;

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AiProvider;
use App\Models\User;
use App\Services\ActivityLogger;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

/**
 * Comptes utilisateurs : création, rôle unique, rattachement à un
 * responsable commercial, fournisseur IA, activation / désactivation.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $modelLabel = 'utilisateur';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Utilisateurs';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    /** Rôles qu'un administrateur peut attribuer (super admin : réservé au super admin). */
    public static function assignableRoles(): array
    {
        $isSuper = auth()->user()?->isSuperAdmin() ?? false;

        return collect(Role::cases())
            ->reject(fn (Role $r) => $r === Role::SuperAdmin && ! $isSuper)
            ->mapWithKeys(fn (Role $r) => [$r->value => $r->label()])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identité')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nom complet')->required()->maxLength(120),
                    TextInput::make('email')->label('E-mail')->email()->required()->maxLength(190)
                        ->unique(ignoreRecord: true),
                    TextInput::make('phone')->label('Téléphone')->tel()->maxLength(30),
                    Toggle::make('is_active')->label('Compte actif')->default(true)
                        ->helperText('Un compte désactivé ne peut plus se connecter.')
                        ->disabled(fn (?User $record) => $record && $record->is(auth()->user())),
                ]),
            Section::make('Rôle et équipe')
                ->columns(2)
                ->schema([
                    Select::make('role')->label('Rôle')
                        ->options(fn () => static::assignableRoles())
                        ->required()
                        ->live()
                        ->disabled(fn (?User $record) => $record && $record->is(auth()->user()))
                        ->helperText(fn (?User $record) => $record && $record->is(auth()->user())
                            ? 'Vous ne pouvez pas modifier votre propre rôle.' : null),
                    Select::make('manager_id')->label('Responsable commercial')
                        ->options(fn (?User $record) => User::role(Role::SalesManager->value)
                            ->when($record, fn (Builder $q) => $q->whereKeyNot($record->id))
                            ->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->visible(fn (Get $get) => in_array($get('role'), [Role::SalesRep->value, Role::User->value], true))
                        ->helperText('Le responsable voit les prospects, ventes et rapports de son équipe.'),
                    Select::make('ai_provider_id')->label('Fournisseur IA')
                        ->options(fn () => AiProvider::active()->orderBy('name')->pluck('name', 'id'))
                        ->placeholder('Fournisseur par défaut'),
                ]),
            Section::make('Mot de passe')
                ->schema([
                    TextInput::make('password')->label(fn (string $operation) => $operation === 'create' ? 'Mot de passe' : 'Nouveau mot de passe')
                        ->password()->revealable()
                        ->rule(Password::min(8)->letters()->numbers())
                        ->required(fn (string $operation) => $operation === 'create')
                        ->dehydrated(fn (?string $state) => filled($state))
                        ->confirmed()
                        ->helperText(fn (string $operation) => $operation === 'edit' ? 'Laisser vide pour conserver le mot de passe actuel.' : 'Au moins 8 caractères, avec lettres et chiffres.'),
                    TextInput::make('password_confirmation')->label('Confirmation')
                        ->password()->revealable()
                        ->required(fn (string $operation) => $operation === 'create')
                        ->dehydrated(false),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['roles', 'manager']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nom')->searchable()->sortable(),
                TextColumn::make('email')->label('E-mail')->searchable()->copyable(),
                TextColumn::make('phone')->label('Téléphone')->toggleable(),
                TextColumn::make('roles.name')->label('Rôle')->badge()
                    ->formatStateUsing(fn (string $state) => Role::tryFrom($state)?->label() ?? $state),
                TextColumn::make('manager.name')->label('Responsable')->placeholder('—')->toggleable(),
                IconColumn::make('is_active')->label('Actif')->boolean(),
                TextColumn::make('last_login_at')->label('Dernière connexion')->since()->placeholder('Jamais')->sortable(),
                TextColumn::make('prospects_count')->label('Prospects')->counts('prospects')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Rôle')
                    ->options(collect(Role::cases())->mapWithKeys(fn (Role $r) => [$r->value => $r->label()]))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $role) => $q->role($role))),
                TernaryFilter::make('is_active')->label('Actif'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->label('Supprimer')
                    ->modalDescription('Le compte est désactivé et masqué. Ses données commerciales sont conservées et peuvent être réattribuées.')
                    ->before(fn (User $record) => $record->forceFill(['is_active' => false])->save())
                    ->after(fn (User $record) => app(ActivityLogger::class)->log('user.deleted', $record, ['email' => $record->email])),
                RestoreAction::make()
                    ->after(fn (User $record) => app(ActivityLogger::class)->log('user.restored', $record)),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
