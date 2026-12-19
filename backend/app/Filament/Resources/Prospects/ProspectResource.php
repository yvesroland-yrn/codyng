<?php

namespace App\Filament\Resources\Prospects;

use App\Enums\ConsentStatus;
use App\Enums\InterestLevel;
use App\Enums\ProspectStage;
use App\Filament\Resources\Prospects\Pages\ListProspects;
use App\Filament\Resources\Prospects\Pages\ViewProspect;
use App\Models\Prospect;
use App\Models\User;
use App\Services\ActivityLogger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Suivi des prospects de l'équipe (lecture). Les fiches se créent et se
 * modifient dans l'application mobile par leur propriétaire ; ici, un
 * administrateur ou un responsable peut les consulter et les réattribuer.
 */
class ProspectResource extends Resource
{
    protected static ?string $model = Prospect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Commercial';

    protected static ?string $modelLabel = 'prospect';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Prospects';

    protected static ?string $recordTitleAttribute = 'first_name';

    protected static ?int $navigationSort = 1;

    public static function getRecordTitle(?Model $record): string
    {
        return $record?->full_name ?? '';
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return parent::canViewAny() && ($user->can('prospects.view_team') || $user->canSeeAllData());
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /** Cloisonnement : un responsable ne voit que son équipe. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    /** Commerciaux vers qui une fiche peut être réattribuée. */
    public static function assignableOwners(User $actor): array
    {
        return User::query()
            ->where('is_active', true)
            ->when(! $actor->canSeeAllData(), fn (Builder $q) => $q->whereIn('id', $actor->visibleUserIds()))
            ->permission('prospects.manage')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function reassignAction(): Action
    {
        return Action::make('reassign')
            ->label('Réattribuer')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->visible(fn () => auth()->user()->can('prospects.view_team') || auth()->user()->canSeeAllData())
            ->schema([
                Select::make('user_id')->label('Nouveau responsable de la fiche')
                    ->options(fn () => static::assignableOwners(auth()->user()))
                    ->searchable()->required(),
            ])
            ->modalDescription('La fiche, ses relances en attente et son historique passent au nouveau commercial.')
            ->action(function (Prospect $record, array $data) {
                $actor = auth()->user();
                $target = (int) $data['user_id'];
                abort_unless($actor->canAccessOwnedRecord($record->user_id), 403);
                abort_unless(array_key_exists($target, static::assignableOwners($actor)), 403);
                $from = $record->user_id;
                if ($from === $target) {
                    return;
                }
                DB::transaction(function () use ($record, $target) {
                    $record->update(['user_id' => $target]);
                    $record->reminders()->where('status', 'pending')->update(['user_id' => $target]);
                });
                app(ActivityLogger::class)->log('prospect.reassigned', $record, ['from' => $from, 'to' => $target]);
                Notification::make()->success()->title('Prospect réattribué')->send();
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identité')->columns(3)->schema([
                TextEntry::make('full_name')->label('Nom'),
                TextEntry::make('phone')->label('Téléphone')->copyable()->placeholder('—'),
                TextEntry::make('email')->label('E-mail')->placeholder('—'),
                TextEntry::make('city')->label('Ville')->placeholder('—'),
                TextEntry::make('profession')->label('Profession')->placeholder('—'),
                TextEntry::make('user.name')->label('Commercial'),
            ]),
            Section::make('Suivi commercial')->columns(3)->schema([
                TextEntry::make('stage')->label('Étape')->badge(),
                TextEntry::make('interest_level')->label('Intérêt')->badge()->placeholder('Non évalué'),
                TextEntry::make('source.name')->label('Source')->placeholder('—'),
                TextEntry::make('consent_status')->label('Consentement')->badge(),
                IconEntry::make('do_not_contact')->label('Ne plus contacter')->boolean()
                    ->trueIcon(Heroicon::OutlinedNoSymbol)->trueColor('danger')
                    ->falseIcon(Heroicon::OutlinedCheckCircle)->falseColor('success')
                    ->tooltip(fn (Prospect $record) => $record->do_not_contact ? 'Le prospect a demandé à ne plus être contacté.' : 'Contact autorisé'),
                TextEntry::make('last_contacted_at')->label('Dernier contact')->since()->placeholder('Jamais'),
                TextEntry::make('next_follow_up_at')->label('Prochaine relance')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('interests')->label('Centres d\'intérêt')->badge()->placeholder('—'),
                TextEntry::make('needs')->label('Besoins exprimés')->placeholder('—'),
                TextEntry::make('lost_reason')->label('Raison de la perte')->placeholder('—')
                    ->visible(fn (Prospect $record) => $record->stage === ProspectStage::Lost),
            ]),
            Section::make('Dernières interactions')->collapsible()->schema([
                RepeatableEntry::make('latestInteractions')->hiddenLabel()
                    ->state(fn (Prospect $record) => $record->interactions()->latest('occurred_at')->limit(10)->get())
                    ->columns(3)
                    ->schema([
                        TextEntry::make('occurred_at')->label('Date')->dateTime('d/m/Y H:i'),
                        TextEntry::make('type')->label('Type')->badge(),
                        TextEntry::make('summary')->label('Résumé')->placeholder('—'),
                    ])
                    ->placeholder('Aucune interaction enregistrée.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'source']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('first_name')->label('Nom')
                    ->formatStateUsing(fn (Prospect $record) => $record->full_name)
                    ->description(fn (Prospect $record) => $record->city)
                    ->searchable(['first_name', 'last_name', 'phone', 'phone_normalized', 'email']),
                TextColumn::make('phone')->label('Téléphone')->toggleable(),
                TextColumn::make('stage')->label('Étape')->badge()->sortable(),
                TextColumn::make('interest_level')->label('Intérêt')->badge()->placeholder('—')->sortable(),
                IconColumn::make('do_not_contact')->label('Opposition')->boolean()
                    ->trueIcon(Heroicon::OutlinedNoSymbol)->trueColor('danger')
                    ->falseIcon(Heroicon::OutlinedCheck)->falseColor('gray'),
                TextColumn::make('user.name')->label('Commercial')->sortable(),
                TextColumn::make('source.name')->label('Source')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_contacted_at')->label('Dernier contact')->since()->placeholder('Jamais')->sortable(),
                TextColumn::make('created_at')->label('Créé le')->date('d/m/Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('stage')->label('Étape')->options(ProspectStage::class)->multiple(),
                SelectFilter::make('interest_level')->label('Intérêt')->options(InterestLevel::class),
                SelectFilter::make('consent_status')->label('Consentement')->options(ConsentStatus::class),
                SelectFilter::make('user_id')->label('Commercial')
                    ->options(fn () => static::assignableOwners(auth()->user())),
                TernaryFilter::make('do_not_contact')->label('Ne plus contacter'),
            ])
            ->recordActions([
                ViewAction::make(),
                static::reassignAction(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProspects::route('/'),
            'view' => ViewProspect::route('/{record}'),
        ];
    }
}
