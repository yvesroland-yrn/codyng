<?php

namespace App\Filament\Resources\MessageTemplates;

use App\Enums\Channel;
use App\Enums\MessageTone;
use App\Enums\MessageType;
use App\Filament\Resources\MessageTemplates\Pages\ManageMessageTemplates;
use App\Filament\Support\Compliance;
use App\Models\MessageTemplate;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Modèles de messages partagés avec tous les commerciaux (user_id null).
 * Les modèles personnels restent gérés dans l'application mobile.
 */
class MessageTemplateResource extends Resource
{
    protected static ?string $model = MessageTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Commercial';

    protected static ?string $modelLabel = 'modèle de message';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Modèles de messages';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('user_id');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('name')->label('Nom')->required()->maxLength(160)->columnSpanFull(),
            Select::make('type')->label('Type')->options(MessageType::class)->required(),
            Select::make('tone')->label('Ton')->options(MessageTone::class)->required(),
            Select::make('channel')->label('Canal')->options(Channel::class)->default(Channel::Whatsapp->value)->required(),
            Textarea::make('body')->label('Texte')->required()->rows(7)->maxLength(4000)->columnSpanFull()
                ->rule(Compliance::rule())
                ->helperText('Variables : {prenom} {nom} {ville} {produit} {prix} {vendeur}. Laissez toujours au prospect la possibilité de refuser d\'être recontacté.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nom')->searchable()->sortable()
                    ->description(fn (MessageTemplate $record) => str($record->body)->limit(90)),
                TextColumn::make('type')->label('Type')->badge(),
                TextColumn::make('tone')->label('Ton'),
                TextColumn::make('channel')->label('Canal'),
                TextColumn::make('updated_at')->label('Modifié')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->label('Type')->options(MessageType::class),
                SelectFilter::make('tone')->label('Ton')->options(MessageTone::class),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMessageTemplates::route('/')];
    }
}
