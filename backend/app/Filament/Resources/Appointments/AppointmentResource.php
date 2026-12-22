<?php

namespace App\Filament\Resources\Appointments;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Models\ProspectReminder;
use App\Services\ReminderService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Rendez-vous pris par l'agent ou par l'équipe (aussi visibles dans les relances de l'application). */
class AppointmentResource extends Resource
{
    protected static ?string $model = ProspectReminder::class;

    protected static ?string $slug = 'appointments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Agent client';

    protected static ?string $modelLabel = 'rendez-vous';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Rendez-vous';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->where('type', ReminderType::Meeting)->whereHas('prospect');
    }

    public static function table(Table $table): Table
    {
        $pending = fn (ProspectReminder $record) => $record->status === ReminderStatus::Pending && static::canEdit($record);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['prospect', 'user']))
            ->defaultSort('due_at')
            ->emptyStateHeading('Aucun rendez-vous')
            ->emptyStateDescription('Activez les rendez-vous dans « Mon agent » pour que vos clients choisissent un créneau.')
            ->columns([
                TextColumn::make('due_at')->label('Date')->dateTime('d/m/Y H:i', timezone: config('codyng.defaults.timezone'))->sortable(),
                TextColumn::make('prospect.full_name')->label('Client')->description(fn (ProspectReminder $record) => $record->prospect->phone),
                TextColumn::make('note')->label('Objet')->wrap()->placeholder('—'),
                TextColumn::make('user.name')->label('Responsable'),
                TextColumn::make('origin')->label('Pris par')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => $state === 'ai' ? 'Agent IA' : 'Équipe'),
                TextColumn::make('status')->label('État')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('État')->options(ReminderStatus::class)->default(ReminderStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('complete')->label('Effectué')->icon(Heroicon::OutlinedCheck)->visible($pending)
                    ->action(fn (ProspectReminder $record) => app(ReminderService::class)->complete($record, auth()->user(), [
                        'interaction_type' => 'meeting', 'summary' => 'Rendez-vous effectué'.($record->note ? " : {$record->note}" : ''),
                    ])),
                Action::make('cancel')->label('Annuler')->icon(Heroicon::OutlinedXMark)->color('danger')->visible($pending)
                    ->requiresConfirmation()
                    ->modalDescription('Le créneau redevient libre. Le client n\'est pas prévenu automatiquement.')
                    ->action(fn (ProspectReminder $record) => app(ReminderService::class)->cancel($record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAppointments::route('/')];
    }
}
