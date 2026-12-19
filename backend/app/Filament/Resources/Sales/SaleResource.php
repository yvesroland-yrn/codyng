<?php

namespace App\Filament\Resources\Sales;

use App\Filament\Resources\Sales\Pages\ListSales;
use App\Filament\Resources\Sales\Pages\ViewSale;
use App\Models\Sale;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Ventes enregistrées par les commerciaux (lecture seule). */
class SaleResource extends Resource
{
    protected static ?string $model = Sale::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Commercial';

    protected static ?string $modelLabel = 'vente';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Ventes';

    protected static ?int $navigationSort = 3;

    public const STATUSES = ['confirmed' => 'Confirmée', 'cancelled' => 'Annulée'];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Vente')->columns(3)->schema([
                TextEntry::make('sold_at')->label('Date')->dateTime('d/m/Y H:i'),
                TextEntry::make('customer.name')->label('Client'),
                TextEntry::make('user.name')->label('Commercial'),
                TextEntry::make('status')->label('Statut')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state),
                TextEntry::make('campaign.name')->label('Campagne')->placeholder('—'),
                TextEntry::make('total_amount')->label('Total')->money('XOF', locale: 'fr'),
                TextEntry::make('notes')->label('Notes')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Articles')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('product.name')->label('Produit'),
                    TextEntry::make('quantity')->label('Quantité'),
                    TextEntry::make('unit_price')->label('Prix unitaire')->money('XOF', locale: 'fr'),
                    TextEntry::make('line_total')->label('Total')->money('XOF', locale: 'fr'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'user', 'campaign']))
            ->defaultSort('sold_at', 'desc')
            ->columns([
                TextColumn::make('sold_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('customer.name')->label('Client')->searchable(),
                TextColumn::make('user.name')->label('Commercial'),
                TextColumn::make('campaign.name')->label('Campagne')->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Statut')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'confirmed' ? 'success' : 'gray'),
                TextColumn::make('total_amount')->label('Montant')->money('XOF', locale: 'fr')->sortable()
                    ->summarize(Sum::make()->label('Total')->money('XOF', locale: 'fr')
                        ->query(fn ($query) => $query->where('status', 'confirmed'))),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(self::STATUSES)->default('confirmed'),
                SelectFilter::make('user_id')->label('Commercial')
                    ->options(fn () => User::query()
                        ->when(! auth()->user()->canSeeAllData(), fn (Builder $q) => $q->whereIn('id', auth()->user()->visibleUserIds()))
                        ->orderBy('name')->pluck('name', 'id')),
                Filter::make('period')->label('Période')
                    ->schema([
                        DatePicker::make('from')->label('Du'),
                        DatePicker::make('until')->label('Au'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('sold_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('sold_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSales::route('/'),
            'view' => ViewSale::route('/{record}'),
        ];
    }
}
