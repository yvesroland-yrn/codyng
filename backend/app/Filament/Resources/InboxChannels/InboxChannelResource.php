<?php

namespace App\Filament\Resources\InboxChannels;

use App\Enums\InboxChannelType;
use App\Filament\Resources\InboxChannels\Pages\CreateInboxChannel;
use App\Filament\Resources\InboxChannels\Pages\EditInboxChannel;
use App\Filament\Resources\InboxChannels\Pages\ListInboxChannels;
use App\Inbox\ChannelDrivers;
use App\Inbox\ChannelException;
use App\Models\InboxChannel;
use App\Services\ActivityLogger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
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
use UnitEnum;

/**
 * Canaux clients : robot Telegram, numéro WhatsApp Business, boîte e-mail.
 * Les secrets sont chiffrés en base et jamais réaffichés.
 */
class InboxChannelResource extends Resource
{
    protected static ?string $model = InboxChannel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static string|UnitEnum|null $navigationGroup = 'Agent client';

    protected static ?string $modelLabel = 'canal';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Canaux';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 5;

    /** Champs secrets : vides à l'affichage, conservés si on ne les remplit pas. */
    public const SECRETS = ['token', 'access_token', 'app_secret', 'password'];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        $is = fn (InboxChannelType $type) => fn (Get $get) => static::type($get('type')) === $type;

        return $schema->columns(1)->components([
            Section::make('Canal')->columns(2)->schema([
                Select::make('type')->label('Type')->options(InboxChannelType::class)->required()->live()
                    ->default(InboxChannelType::Telegram->value)->disabledOn('edit')
                    ->afterStateUpdated(fn ($state, callable $set) => $set('auto_reply', static::type($state)?->supportsAutoReply() ?? false)),
                TextInput::make('name')->label('Nom')->required()->maxLength(120)
                    ->helperText('Pour vous repérer. Pour un e-mail, c\'est aussi le nom affiché à vos clients.'),
                Toggle::make('is_active')->label('Canal actif')->default(true),
                Toggle::make('auto_reply')->label('L\'agent IA répond automatiquement')->default(true)
                    ->helperText('L\'agent répond seulement aux clients qui écrivent ; il n\'envoie jamais le premier message.')
                    ->hidden($is(InboxChannelType::Email)),
            ]),
            Section::make('Telegram')->visible($is(InboxChannelType::Telegram))
                ->description('Dans Telegram, écrivez à @BotFather, envoyez /newbot, choisissez un nom, puis copiez le jeton reçu.')
                ->schema([static::secret('token', 'Jeton du robot')]),
            Section::make('WhatsApp Business')->visible($is(InboxChannelType::Whatsapp))->columns(2)
                ->description('Ces valeurs viennent de votre application sur developers.facebook.com, rubrique WhatsApp.')
                ->schema([
                    TextInput::make('credentials.phone_number_id')->label('ID du numéro de téléphone')->required()->regex('/^\d+$/')->maxLength(40),
                    TextInput::make('credentials.business_account_id')->label('ID du compte WhatsApp Business')->required()->regex('/^\d+$/')->maxLength(40),
                    static::secret('access_token', 'Jeton d\'accès permanent'),
                    static::secret('app_secret', 'Clé secrète de l\'application'),
                ]),
            Section::make('À coller dans Meta')->columns(1)
                ->visible(fn (Get $get, string $operation) => $operation === 'edit' && static::type($get('type')) === InboxChannelType::Whatsapp)
                ->description('WhatsApp → Configuration → Webhook : collez ces deux valeurs, validez, puis abonnez le champ « messages ».')
                ->schema([
                    TextEntry::make('webhook_url')->label('URL de rappel')->state(fn (?InboxChannel $record) => $record?->webhookUrl())->copyable(),
                    TextEntry::make('verify_token')->label('Code de vérification')->state(fn (?InboxChannel $record) => $record?->credential('webhook_secret'))->copyable(),
                ]),
            Section::make('Boîte e-mail')->visible($is(InboxChannelType::Email))->columns(2)
                ->description('Pour Gmail, créez un « mot de passe d\'application » (compte Google → Sécurité) ; votre mot de passe habituel ne fonctionne pas. Les e-mails sont regroupés ici, et vous y répondez vous-même.')
                ->schema([
                    TextInput::make('credentials.email')->label('Adresse e-mail')->email()->required()->maxLength(190),
                    static::secret('password', 'Mot de passe d\'application'),
                    TextInput::make('credentials.imap_host')->label('Serveur de réception (IMAP)')->required()->default('imap.gmail.com')->maxLength(190),
                    Select::make('credentials.imap_port')->label('Port IMAP')->options([993 => '993 (SSL)', 143 => '143 (STARTTLS)'])->default(993)->required(),
                    TextInput::make('credentials.smtp_host')->label('Serveur d\'envoi (SMTP)')->required()->default('smtp.gmail.com')->maxLength(190),
                    Select::make('credentials.smtp_port')->label('Port SMTP')->options([465 => '465 (SSL)', 587 => '587 (STARTTLS)'])->default(465)->required(),
                    TextInput::make('credentials.folder')->label('Dossier ou libellé')->placeholder('INBOX')->maxLength(190)
                        ->helperText('Vide = boîte de réception. Indiquez un libellé pour ne relever que vos e-mails clients.'),
                ]),
        ]);
    }

    private static function secret(string $key, string $label): TextInput
    {
        $saved = fn (?InboxChannel $record) => filled($record?->credential($key));

        return TextInput::make("credentials.{$key}")
            ->label(fn (?InboxChannel $record) => $saved($record) ? "{$label} (enregistré)" : $label)
            ->password()->autocomplete('new-password')->maxLength(1000)
            ->required(fn (?InboxChannel $record) => ! $saved($record))
            ->helperText(fn (?InboxChannel $record) => $saved($record) ? 'Laisser vide pour conserver la valeur actuelle.' : 'Chiffré en base, jamais réaffiché. Ne l\'envoyez à personne.');
    }

    private static function type(mixed $state): ?InboxChannelType
    {
        return $state instanceof InboxChannelType ? $state : InboxChannelType::tryFrom((string) $state);
    }

    /** Vérifie les identifiants auprès de la plateforme et branche le canal. */
    public static function connect(InboxChannel $channel): void
    {
        try {
            $address = app(ChannelDrivers::class)->for($channel->type)->connect($channel);
            $channel->update(['address' => $address, 'connected_at' => now(), 'last_error' => null]);
            app(ActivityLogger::class)->log('inbox_channel.connected', $channel, ['type' => $channel->type->value]);
            Notification::make()->success()->title('Canal connecté')->body(match ($channel->type) {
                InboxChannelType::Telegram => "Écrivez à {$address} dans Telegram pour essayer.",
                InboxChannelType::Whatsapp => 'Collez maintenant l\'URL de rappel et le code de vérification dans Meta.',
                InboxChannelType::Email => 'Les e-mails arriveront dans la boîte de réception.',
            })->persistent()->send();
        } catch (ChannelException $e) {
            $channel->update(['connected_at' => null, 'last_error' => $e->getMessage()]);
            Notification::make()->danger()->title('Connexion impossible')->body($e->getMessage())->persistent()->send();
        }
    }

    public static function connectAction(): Action
    {
        return Action::make('connect')
            ->label(fn (InboxChannel $record) => $record->connected_at ? 'Reconnecter' : 'Connecter')
            ->icon(Heroicon::OutlinedBolt)->color('gray')
            ->visible(fn (InboxChannel $record) => static::canEdit($record))
            ->action(fn (InboxChannel $record) => static::connect($record));
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription('Les conversations de ce canal seront effacées. Les commandes et les prospects sont conservés.')
            ->before(function (InboxChannel $record) {
                rescue(fn () => app(ChannelDrivers::class)->for($record->type)->disconnect($record), report: false);
                app(ActivityLogger::class)->log('inbox_channel.deleted', $record, ['type' => $record->type->value]);
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->emptyStateHeading('Aucun canal pour l\'instant')
            ->emptyStateDescription('Commencez par Telegram : il suffit d\'un jeton donné par @BotFather.')
            ->columns([
                TextColumn::make('type')->label('Type')->badge(),
                TextColumn::make('name')->label('Nom')->description(fn (InboxChannel $record) => $record->last_error ?? $record->address)->wrap(),
                IconColumn::make('connected')->label('Connecté')->boolean()->state(fn (InboxChannel $record) => $record->connected_at !== null),
                IconColumn::make('is_active')->label('Actif')->boolean(),
                IconColumn::make('auto_reply')->label('Réponses auto')->boolean()
                    ->state(fn (InboxChannel $record) => $record->type->supportsAutoReply() ? $record->auto_reply : null)->placeholder('—'),
            ])
            ->recordActions([
                Action::make('open')->label('Ouvrir')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')->iconButton()
                    ->url(fn (InboxChannel $record) => $record->publicLink(), shouldOpenInNewTab: true)
                    ->visible(fn (InboxChannel $record) => $record->publicLink() !== null),
                static::connectAction(),
                EditAction::make()->iconButton(),
                static::deleteAction()->iconButton(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInboxChannels::route('/'),
            'create' => CreateInboxChannel::route('/create'),
            'edit' => EditInboxChannel::route('/{record}/edit'),
        ];
    }
}
