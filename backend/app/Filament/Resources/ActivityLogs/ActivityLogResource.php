<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Models\ActivityLog;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Journal d'audit des actions sensibles (lecture seule, non modifiable). */
class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $modelLabel = 'entrée du journal';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Journal d\'activité';

    protected static ?int $navigationSort = 3;

    /** Libellés des actions journalisées. */
    public const ACTIONS = [
        'auth.login' => 'Connexion',
        'auth.failed' => 'Échec de connexion',
        'auth.registered' => 'Inscription',
        'auth.logout_all' => 'Déconnexion de tous les appareils',
        'auth.password_changed' => 'Mot de passe modifié',
        'user.created' => 'Utilisateur créé',
        'user.updated' => 'Utilisateur modifié',
        'user.deleted' => 'Utilisateur supprimé',
        'user.restored' => 'Utilisateur restauré',
        'role.permissions_updated' => 'Permissions d\'un rôle modifiées',
        'prospect.created' => 'Prospect créé',
        'prospect.archived' => 'Prospect archivé',
        'prospect.erased' => 'Prospect effacé (droit à l\'oubli)',
        'prospect.opted_out' => 'Opposition du prospect',
        'prospect.reassigned' => 'Prospect réattribué',
        'sale.recorded' => 'Vente enregistrée',
        'sale.cancelled' => 'Vente annulée',
        'catalog.product_created' => 'Produit ajouté',
        'catalog.product_updated' => 'Produit modifié',
        'catalog.product_deleted' => 'Produit retiré',
        'ai_provider.created' => 'Fournisseur IA ajouté',
        'ai_provider.updated' => 'Fournisseur IA modifié',
        'ai_provider.deleted' => 'Fournisseur IA supprimé',
        'ai.action_confirmed' => 'Action de l\'agent IA confirmée',
        'privacy.exported' => 'Export des données personnelles',
        'privacy.account_deleted' => 'Compte supprimé par l\'utilisateur',
    ];

    public static function actionLabel(string $action): string
    {
        return self::ACTIONS[$action] ?? $action;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('created_at')->label('Date')->dateTime('d/m/Y H:i:s'),
            TextEntry::make('action')->label('Action')->formatStateUsing(fn (string $state) => static::actionLabel($state))
                ->helperText(fn (ActivityLog $record) => $record->action),
            TextEntry::make('user.name')->label('Utilisateur')->placeholder('Système'),
            TextEntry::make('subject')->label('Objet')
                ->state(fn (ActivityLog $record) => $record->subject_type ? class_basename($record->subject_type).' #'.$record->subject_id : null)
                ->placeholder('—'),
            TextEntry::make('ip')->label('Adresse IP')->placeholder('—'),
            TextEntry::make('user_agent')->label('Appareil')->placeholder('—'),
            KeyValueEntry::make('properties')->label('Détails')->columnSpanFull()
                ->state(fn (ActivityLog $record) => collect($record->properties ?? [])
                    ->map(fn ($v) => is_scalar($v) || $v === null ? (is_bool($v) ? ($v ? 'oui' : 'non') : (string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE))
                    ->all())
                ->placeholder('—'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('user.name')->label('Utilisateur')->placeholder('Système')->searchable(),
                TextColumn::make('action')->label('Action')->badge()
                    ->formatStateUsing(fn (string $state) => static::actionLabel($state))
                    ->color(fn (string $state) => match (true) {
                        str_starts_with($state, 'auth.failed'), str_ends_with($state, 'deleted'), str_ends_with($state, 'erased') => 'danger',
                        str_starts_with($state, 'ai') => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('subject_type')->label('Objet')
                    ->formatStateUsing(fn (ActivityLog $record) => class_basename($record->subject_type).' #'.$record->subject_id)
                    ->placeholder('—'),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')->label('Action')->options(self::ACTIONS)->searchable(),
                SelectFilter::make('user_id')->label('Utilisateur')
                    ->options(fn () => User::withTrashed()->orderBy('name')->pluck('name', 'id'))->searchable(),
                Filter::make('period')->label('Période')
                    ->schema([DatePicker::make('from')->label('Du'), DatePicker::make('until')->label('Au')])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListActivityLogs::route('/')];
    }
}
