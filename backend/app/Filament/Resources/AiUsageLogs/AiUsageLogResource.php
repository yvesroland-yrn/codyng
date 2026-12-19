<?php

namespace App\Filament\Resources\AiUsageLogs;

use App\Filament\Resources\AiUsageLogs\Pages\ListAiUsageLogs;
use App\Models\AiUsageLog;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Consommation IA : chaque appel, ses jetons et son coût (lecture seule). */
class AiUsageLogResource extends Resource
{
    protected static ?string $model = AiUsageLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Intelligence artificielle';

    protected static ?string $modelLabel = 'appel IA';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Consommation IA';

    protected static ?int $navigationSort = 2;

    public const FEATURES = [
        'chat' => 'Agent (discussion)',
        'message_generator' => 'Générateur de messages',
        'qualification' => 'Qualification de prospect',
        'recommendation' => 'Recommandation de produits',
        'connection_test' => 'Test de connexion',
    ];

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'provider']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('user.name')->label('Utilisateur')->placeholder('—')->searchable(),
                TextColumn::make('feature')->label('Fonction')
                    ->formatStateUsing(fn (string $state) => self::FEATURES[$state] ?? $state),
                TextColumn::make('provider.name')->label('Fournisseur')->placeholder('—')
                    ->description(fn (AiUsageLog $record) => $record->model),
                TextColumn::make('input_tokens')->label('Jetons entrée')->numeric(locale: 'fr')
                    ->summarize(Sum::make()->label('')->numeric(locale: 'fr')),
                TextColumn::make('output_tokens')->label('Jetons sortie')->numeric(locale: 'fr')
                    ->summarize(Sum::make()->label('')->numeric(locale: 'fr')),
                TextColumn::make('cost_usd')->label('Coût')->money('USD', locale: 'fr', decimalPlaces: 4)->sortable()
                    ->summarize(Sum::make()->label('Total')->money('USD', locale: 'fr', decimalPlaces: 2)),
                TextColumn::make('latency_ms')->label('Durée')->suffix(' ms')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Statut')->badge()
                    ->color(fn (string $state) => $state === 'success' ? 'success' : 'danger')
                    ->tooltip(fn (AiUsageLog $record) => $record->error),
            ])
            ->filters([
                SelectFilter::make('feature')->label('Fonction')->options(self::FEATURES),
                SelectFilter::make('ai_provider_id')->label('Fournisseur')->relationship('provider', 'name'),
                SelectFilter::make('user_id')->label('Utilisateur')
                    ->options(fn () => User::orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('status')->label('Statut')->options(['success' => 'Succès', 'error' => 'Erreur']),
                Filter::make('period')->label('Période')
                    ->schema([DatePicker::make('from')->label('Du')->default(now()->startOfMonth()), DatePicker::make('until')->label('Au')])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAiUsageLogs::route('/')];
    }
}
