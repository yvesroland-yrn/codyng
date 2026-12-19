<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Support\Compliance;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Catalogue FOREVER. Seules des informations officielles doivent y être
 * saisies : l'agent IA s'appuie exclusivement sur ces fiches.
 */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?string $modelLabel = 'produit';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Produits';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Fiche produit')
                ->description('Uniquement des informations issues des sources officielles FOREVER. Aucune propriété médicale.')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nom')->required()->maxLength(160),
                    TextInput::make('reference')->label('Référence')->required()->maxLength(40)->unique(ignoreRecord: true),
                    Select::make('product_category_id')->label('Catégorie')
                        ->relationship('category', 'name')->required()->searchable()->preload(),
                    TextInput::make('format')->label('Format')->maxLength(80)->placeholder('ex. 1 L, 60 comprimés'),
                    TextInput::make('price')->label('Prix (FCFA)')->numeric()->minValue(0)->suffix('FCFA')
                        ->helperText('Laisser vide si le prix officiel n\'est pas connu.'),
                    Toggle::make('is_available')->label('Disponible')->default(true)->inline(false),
                    FileUpload::make('image_path')->label('Image')->image()->disk(config('codyng.media_disk'))->directory('products')
                        ->maxSize(2048)->columnSpanFull(),
                ]),
            Section::make('Contenu commercial')
                ->schema([
                    Textarea::make('description')->label('Description')->rows(4),
                    Textarea::make('composition')->label('Composition')->rows(3),
                    TagsInput::make('selling_points')->label('Points forts')
                        ->placeholder('Ajouter un point fort puis Entrée')
                        ->helperText('Avantages factuels uniquement (pas de promesse de guérison).')
                        ->rule(Compliance::rule()),
                    Textarea::make('usage_instructions')->label('Conseils d\'utilisation')->rows(3),
                    TextInput::make('official_source_url')->label('Source officielle')->url()->maxLength(255),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                ImageEntry::make('image_path')->label('Image')->disk(config('codyng.media_disk'))->placeholder('Aucune image'),
                TextEntry::make('name')->label('Nom'),
                TextEntry::make('reference')->label('Référence'),
                TextEntry::make('category.name')->label('Catégorie'),
                TextEntry::make('format')->label('Format')->placeholder('—'),
                TextEntry::make('price')->label('Prix')->money('XOF', locale: 'fr')->placeholder('Non renseigné'),
                IconEntry::make('is_available')->label('Disponible')->boolean(),
                TextEntry::make('last_verified_at')->label('Dernière vérification')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('official_source_url')->label('Source officielle')->url(fn ($state) => $state, true)->placeholder('—'),
            ]),
            Section::make('Contenu commercial')->schema([
                TextEntry::make('description')->label('Description')->placeholder('—'),
                TextEntry::make('composition')->label('Composition')->placeholder('—'),
                TextEntry::make('selling_points')->label('Points forts')->badge()->placeholder('—'),
                TextEntry::make('usage_instructions')->label('Conseils d\'utilisation')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('category'))
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('image_path')->label('')->disk(config('codyng.media_disk'))->square()->size(40),
                TextColumn::make('name')->label('Nom')->searchable()->sortable()
                    ->description(fn (Product $record) => $record->format),
                TextColumn::make('reference')->label('Réf.')->searchable()->sortable(),
                TextColumn::make('category.name')->label('Catégorie')->sortable(),
                TextColumn::make('price')->label('Prix')->money('XOF', locale: 'fr')->sortable()->placeholder('—'),
                IconColumn::make('is_available')->label('Disponible')->boolean(),
                TextColumn::make('updated_at')->label('Modifié')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('product_category_id')->label('Catégorie')->relationship('category', 'name'),
                TernaryFilter::make('is_available')->label('Disponible'),
                TernaryFilter::make('price')->label('Prix renseigné')->nullable(),
                TrashedFilter::make()->label('Produits retirés'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()->label('Retirer'),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()->label('Retirer la sélection')]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'view' => ViewProduct::route('/{record}'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
