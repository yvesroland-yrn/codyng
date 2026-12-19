<?php

namespace App\Filament\Resources\AiProviders;

use App\Ai\AiGateway;
use App\Ai\Data\AiRequest;
use App\Filament\Resources\AiProviders\Pages\CreateAiProvider;
use App\Filament\Resources\AiProviders\Pages\EditAiProvider;
use App\Filament\Resources\AiProviders\Pages\ListAiProviders;
use App\Http\Controllers\Api\V1\Admin\AiProviderController;
use App\Models\AiProvider;
use App\Services\ActivityLogger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;
use UnitEnum;

/**
 * Fournisseurs IA (Claude, OpenAI, compatibles OpenAI). Les clés API sont
 * chiffrées en base, jamais réaffichées ni journalisées.
 */
class AiProviderResource extends Resource
{
    protected static ?string $model = AiProvider::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|UnitEnum|null $navigationGroup = 'Intelligence artificielle';

    protected static ?string $modelLabel = 'fournisseur IA';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Fournisseurs IA';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public const DRIVER_LABELS = [
        'anthropic' => 'Anthropic (Claude)',
        'openai' => 'OpenAI',
        'openai_compatible' => 'Compatible OpenAI (URL personnalisée)',
        'fake' => 'Démonstration (réponses fixes, sans IA)',
    ];

    public static function driverOptions(): array
    {
        $options = array_intersect_key(self::DRIVER_LABELS, array_flip(AiProviderController::DRIVERS));
        if (app()->isProduction()) {
            unset($options['fake']);
        }

        return $options;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Fournisseur')->columns(2)->schema([
                TextInput::make('name')->label('Nom affiché')->required()->maxLength(80)->unique(ignoreRecord: true),
                Select::make('driver')->label('Type')->options(fn () => static::driverOptions())->required()->live()
                    ->afterStateUpdated(function ($state, callable $set, Get $get) {
                        if (blank($get('model')) && in_array($state, ['anthropic', 'openai'], true)) {
                            $set('model', config("codyng.ai.default_models.{$state}"));
                        }
                    }),
                TextInput::make('model')->label('Modèle')->required()->maxLength(120)
                    ->helperText('Identifiant exact du modèle chez le fournisseur (ex. claude-opus-5-5).'),
                TextInput::make('base_url')->label('URL de l\'API')->url()->maxLength(255)
                    ->rule('url:https')
                    ->visible(fn (Get $get) => $get('driver') === 'openai_compatible')
                    ->required(fn (Get $get) => $get('driver') === 'openai_compatible'),
            ]),
            Section::make('Clé API')
                ->description('La clé est chiffrée en base et n\'est jamais réaffichée. Ne la partagez jamais par message.')
                ->visible(fn (Get $get) => $get('driver') !== 'fake')
                ->schema([
                    TextInput::make('api_key')->label(fn (?AiProvider $record) => $record?->hasApiKey() ? 'Remplacer la clé (une clé est enregistrée)' : 'Clé API')
                        ->password()
                        ->autocomplete('new-password')
                        ->maxLength(500)
                        ->dehydrated(fn (?string $state) => filled($state))
                        ->helperText('Laisser vide pour conserver la clé actuelle.'),
                    Toggle::make('remove_api_key')->label('Supprimer la clé enregistrée')
                        ->visible(fn (?AiProvider $record) => $record?->hasApiKey() ?? false)
                        ->dehydrated(false),
                ]),
            Section::make('Usage et coûts')->columns(2)->schema([
                Toggle::make('is_active')->label('Actif')->default(true),
                Toggle::make('is_default')->label('Fournisseur par défaut')
                    ->helperText('Utilisé par les comptes qui n\'ont pas choisi de fournisseur.'),
                TextInput::make('input_price_per_mtok')->label('Prix entrée ($ / million de jetons)')->numeric()->minValue(0)->default(0),
                TextInput::make('output_price_per_mtok')->label('Prix sortie ($ / million de jetons)')->numeric()->minValue(0)->default(0),
                TextInput::make('monthly_budget_usd')->label('Budget mensuel ($)')->numeric()->minValue(0)
                    ->helperText('Vide = pas de plafond global (les quotas par utilisateur s\'appliquent toujours).'),
            ]),
        ]);
    }

    public static function testAction(): Action
    {
        return Action::make('test')
            ->label('Tester')
            ->icon(Heroicon::OutlinedBolt)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Tester la connexion')
            ->modalDescription('Un court message réel est envoyé au fournisseur (quelques jetons facturés).')
            ->visible(fn (AiProvider $record) => static::canEdit($record))
            ->action(function (AiProvider $record) {
                try {
                    $response = app(AiGateway::class)->chat(auth()->user(), new AiRequest(
                        'Tu es un test de connexion.',
                        [['role' => 'user', 'content' => 'Réponds simplement « OK ».']],
                        maxTokens: 1000,
                        feature: 'connection_test',
                    ), $record);
                    Notification::make()->success()->title('Connexion réussie')
                        ->body('Réponse : '.mb_substr((string) $response->text, 0, 200))->send();
                } catch (Throwable $e) {
                    Notification::make()->danger()->title('Échec de la connexion')
                        ->body(mb_substr($e->getMessage(), 0, 300))->persistent()->send();
                }
            });
    }

    public static function table(Table $table): Table
    {
        $monthCost = fn (Builder $q) => $q->where('created_at', '>=', now()->startOfMonth());

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withSum(['usageLogs as month_cost' => $monthCost], 'cost_usd')
                ->withCount(['usageLogs as month_calls' => $monthCost]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nom')->searchable()
                    ->description(fn (AiProvider $record) => self::DRIVER_LABELS[$record->driver] ?? $record->driver),
                TextColumn::make('model')->label('Modèle'),
                IconColumn::make('has_key')->label('Clé')->boolean()
                    ->state(fn (AiProvider $record) => $record->driver === 'fake' ? null : $record->hasApiKey()),
                IconColumn::make('is_active')->label('Actif')->boolean(),
                IconColumn::make('is_default')->label('Défaut')->boolean()
                    ->trueIcon(Heroicon::Star)->trueColor('warning')->falseIcon(null),
                TextColumn::make('month_calls')->label('Appels (mois)'),
                TextColumn::make('month_cost')->label('Coût (mois)')->money('USD', locale: 'fr')->placeholder('0,00 $US'),
            ])
            ->recordActions([
                static::testAction(),
                EditAction::make(),
                DeleteAction::make()->iconButton()
                    ->after(fn (AiProvider $record) => app(ActivityLogger::class)->log('ai_provider.deleted', $record, ['name' => $record->name])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiProviders::route('/'),
            'create' => CreateAiProvider::route('/create'),
            'edit' => EditAiProvider::route('/{record}/edit'),
        ];
    }
}
