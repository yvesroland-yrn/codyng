<?php

namespace App\Filament\Resources\CustomerOrders;

use App\Enums\OrderStatus;
use App\Filament\Pages\Inbox;
use App\Filament\Resources\CustomerOrders\Pages\ListCustomerOrders;
use App\Filament\Resources\CustomerOrders\Pages\ViewCustomerOrder;
use App\Models\CustomerOrder;
use App\Services\CustomerOrderService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Commandes confirmées par les clients auprès de l'agent. */
class CustomerOrderResource extends Resource
{
    protected static ?string $model = CustomerOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Agent client';

    protected static ?string $modelLabel = 'commande';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Commandes';

    protected static ?int $navigationSort = 2;

    /** Les récapitulatifs auxquels le client n'a pas dit oui ne sont pas des commandes. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->where('status', '!=', OrderStatus::Draft);
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->where('status', OrderStatus::New)->count() ?: null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Commande')->columns(3)->schema([
                TextEntry::make('number')->label('Numéro'),
                TextEntry::make('status')->label('État')->badge(),
                TextEntry::make('customer_confirmed_at')->label('Confirmée par le client')->dateTime('d/m/Y H:i'),
                TextEntry::make('customer_name')->label('Client'),
                TextEntry::make('customer_phone')->label('Téléphone')->copyable()
                    ->url(fn (CustomerOrder $record) => "tel:{$record->customer_phone}"),
                TextEntry::make('conversation.channel.type')->label('Canal')->badge()->placeholder('—'),
                TextEntry::make('fulfilment')->label('Mode')->formatStateUsing(fn (string $state) => $state === 'pickup' ? 'Retrait sur place' : 'Livraison'),
                TextEntry::make('delivery_zone')->label('Zone')->placeholder('—'),
                TextEntry::make('delivery_address')->label('Adresse')->placeholder('—'),
                TextEntry::make('notes')->label('Précisions')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Articles')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('product.name')->label('Produit'),
                    TextEntry::make('quantity')->label('Quantité'),
                    TextEntry::make('unit_price')->label('Prix unitaire')->money('XOF', locale: 'fr'),
                    TextEntry::make('line_total')->label('Total')->money('XOF', locale: 'fr'),
                ]),
            ]),
            Section::make('Montant')->columns(3)->schema([
                TextEntry::make('subtotal')->label('Articles')->money('XOF', locale: 'fr'),
                TextEntry::make('delivery_fee')->label('Livraison')->money('XOF', locale: 'fr')->placeholder('À confirmer avec le client'),
                TextEntry::make('total')->label('Total')->money('XOF', locale: 'fr')->weight('bold'),
            ]),
        ]);
    }

    /** @return list<Action> */
    public static function statusActions(): array
    {
        $open = [OrderStatus::New, OrderStatus::Confirmed];

        return [
            static::statusAction('accept', 'Accepter', Heroicon::OutlinedCheck, 'info', [OrderStatus::New]),
            static::statusAction('deliver', 'Livrée et payée', Heroicon::OutlinedTruck, 'success', $open)
                ->requiresConfirmation()
                ->modalDescription('La commande sera enregistrée comme vente et le prospect deviendra client.'),
            static::statusAction('cancel', 'Annuler', Heroicon::OutlinedXMark, 'danger', $open)
                ->requiresConfirmation()
                ->modalDescription('Le client n\'est pas prévenu automatiquement : écrivez-lui depuis la boîte de réception.'),
            Action::make('conversation')->label('Conversation')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('gray')
                ->visible(fn (CustomerOrder $record) => $record->inbox_conversation_id !== null)
                ->url(fn (CustomerOrder $record) => Inbox::getUrl(['conversation' => $record->inbox_conversation_id])),
        ];
    }

    private static function statusAction(string $method, string $label, Heroicon $icon, string $color, array $from): Action
    {
        return Action::make($method)->label($label)->icon($icon)->color($color)
            ->visible(fn (CustomerOrder $record) => in_array($record->status, $from, true) && static::canEdit($record))
            ->action(function (CustomerOrder $record) use ($method) {
                try {
                    $order = app(CustomerOrderService::class)->{$method}($record, auth()->user());
                    $record->refresh();
                    Notification::make()->success()->title("{$order->number} : {$order->status->label()}")->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                }
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['conversation.channel']))
            ->defaultSort('id', 'desc')
            ->poll('30s')
            ->emptyStateHeading('Aucune commande pour l\'instant')
            ->emptyStateDescription('Les commandes confirmées par vos clients sur Telegram ou WhatsApp arrivent ici.')
            ->columns([
                TextColumn::make('number')->label('Numéro')->description(fn (CustomerOrder $record) => $record->customer_confirmed_at?->format('d/m/Y H:i')),
                TextColumn::make('customer_name')->label('Client')->searchable()->description(fn (CustomerOrder $record) => $record->customer_phone),
                TextColumn::make('conversation.channel.type')->label('Canal')->badge()->placeholder('—'),
                TextColumn::make('delivery_zone')->label('Livraison')->placeholder('Retrait'),
                TextColumn::make('total')->label('Total')->money('XOF', locale: 'fr'),
                TextColumn::make('status')->label('État')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('État')
                    ->options(collect(OrderStatus::cases())->reject(fn ($s) => $s === OrderStatus::Draft)->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
            ])
            ->recordActions([ViewAction::make(), static::statusActions()[0]]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomerOrders::route('/'),
            'view' => ViewCustomerOrder::route('/{record}'),
        ];
    }
}
