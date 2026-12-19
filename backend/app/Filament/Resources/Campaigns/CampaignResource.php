<?php

namespace App\Filament\Resources\Campaigns;

use App\Enums\CampaignStatus;
use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Filament\Resources\Campaigns\Pages\ViewCampaign;
use App\Models\Campaign;
use App\Services\CampaignService;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Campagnes de l'équipe : suivi des résultats (création dans l'application). */
class CampaignResource extends Resource
{
    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Commercial';

    protected static ?string $modelLabel = 'campagne';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Campagnes';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    /** Résultats calculés une seule fois par affichage. */
    public static function results(Model $record): array
    {
        static $cache = [];

        return $cache[$record->getKey()] ??= app(CampaignService::class)->results($record);
    }

    public static function infolist(Schema $schema): Schema
    {
        $r = fn (string $key) => fn (Campaign $record) => static::results($record)[$key];

        return $schema->components([
            Section::make('Campagne')->columns(3)->schema([
                TextEntry::make('name')->label('Nom'),
                TextEntry::make('status')->label('Statut')->badge(),
                TextEntry::make('user.name')->label('Créée par'),
                TextEntry::make('starts_on')->label('Début')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('ends_on')->label('Fin')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('products.name')->label('Produits')->badge()->placeholder('—'),
                TextEntry::make('objective')->label('Objectif')->placeholder('—')->columnSpanFull(),
                TextEntry::make('target_audience')->label('Cible')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Résultats (données enregistrées)')->columns(4)->schema([
                TextEntry::make('r_targeted')->label('Prospects ciblés')->state($r('targeted')),
                TextEntry::make('r_contacted')->label('Contactés')->state($r('contacted')),
                TextEntry::make('r_interested')->label('Intéressés')->state($r('interested')),
                TextEntry::make('r_converted')->label('Convertis')->state($r('converted')),
                TextEntry::make('r_rate')->label('Taux de conversion')
                    ->state(fn (Campaign $record) => static::results($record)['conversion_rate'])
                    ->suffix(' %')->placeholder('—'),
                TextEntry::make('r_sales')->label('Ventes')->state($r('sales_count')),
                TextEntry::make('r_revenue')->label('Chiffre d\'affaires')->state($r('revenue'))->money('XOF', locale: 'fr'),
                TextEntry::make('target_conversions')->label('Objectif de conversions')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->withCount([
                'prospects',
                'sales as confirmed_sales_count' => fn (Builder $s) => $s->where('status', 'confirmed'),
            ])->withSum(['sales as revenue' => fn (Builder $s) => $s->where('status', 'confirmed')], 'total_amount'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nom')->searchable()->sortable(),
                TextColumn::make('status')->label('Statut')->badge()->sortable(),
                TextColumn::make('user.name')->label('Commercial'),
                TextColumn::make('starts_on')->label('Période')->date('d/m/Y')
                    ->description(fn (Campaign $record) => $record->ends_on ? 'au '.$record->ends_on->format('d/m/Y') : null)
                    ->placeholder('—'),
                TextColumn::make('prospects_count')->label('Ciblés')->sortable(),
                TextColumn::make('confirmed_sales_count')->label('Ventes')->sortable(),
                TextColumn::make('revenue')->label('CA')->money('XOF', locale: 'fr')->placeholder('0 F CFA')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(CampaignStatus::class),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'view' => ViewCampaign::route('/{record}'),
        ];
    }
}
