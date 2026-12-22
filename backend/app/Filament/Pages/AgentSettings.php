<?php

namespace App\Filament\Pages;

use App\Inbox\BusinessProfile;
use App\Services\ActivityLogger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Tout ce que l'agent peut dire de l'entreprise, en plus du catalogue.
 *
 * @property-read Schema $form
 */
class AgentSettings extends Page
{
    protected static ?string $slug = 'agent';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Agent client';

    protected static ?string $navigationLabel = 'Mon agent';

    protected static ?string $title = 'Mon agent';

    protected static ?int $navigationSort = 4;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function getSubheading(): string
    {
        return 'L\'agent utilise ces informations et le catalogue. Ce qui n\'est pas écrit ici, il le demandera à un conseiller.';
    }

    public function mount(): void
    {
        $this->form->fill(BusinessProfile::load()->all());
    }

    public function form(Schema $schema): Schema
    {
        $enabled = fn (Get $get) => (bool) $get('appointments_enabled');

        return $schema->statePath('data')->components([
            Section::make('Entreprise')->columns(2)->schema([
                TextInput::make('agent_name')->label('Nom de l\'agent')->required()->maxLength(60),
                TextInput::make('business_name')->label('Nom de l\'entreprise')->required()->maxLength(160),
                Textarea::make('description')->label('Présentation')->rows(3)->maxLength(1500)->columnSpanFull(),
                TextInput::make('address')->label('Adresse')->maxLength(300),
                TextInput::make('opening_hours')->label('Horaires')->maxLength(300)->placeholder('Du lundi au samedi, de 8 h à 18 h'),
                TextInput::make('payment_methods')->label('Moyens de paiement')->maxLength(300)->columnSpanFull()
                    ->placeholder('Espèces à la livraison, Orange Money, Wave'),
            ]),
            Section::make('Livraison')->description('Sans zone, l\'agent dit que les frais seront confirmés par un conseiller.')->schema([
                Repeater::make('delivery_zones')->hiddenLabel()->columns(2)->defaultItems(0)->reorderable(false)->addActionLabel('Ajouter une zone')->schema([
                    TextInput::make('name')->label('Zone')->required()->maxLength(120)->distinct()->placeholder('Cocody'),
                    TextInput::make('fee')->label('Frais (F CFA)')->required()->integer()->minValue(0)->maxValue(1000000)->placeholder('1500'),
                ]),
            ]),
            Section::make('Services')->description('Les produits viennent du catalogue. Ajoutez ici vos services, avec leur tarif.')->schema([
                Repeater::make('services')->hiddenLabel()->columns(3)->defaultItems(0)->reorderable(false)->addActionLabel('Ajouter un service')->schema([
                    TextInput::make('name')->label('Service')->required()->maxLength(120),
                    TextInput::make('price')->label('Tarif (F CFA)')->integer()->minValue(0),
                    TextInput::make('description')->label('Précisions')->maxLength(300),
                ]),
            ]),
            Section::make('Rendez-vous')->columns(3)->schema([
                Toggle::make('appointments_enabled')->label('Les clients peuvent prendre rendez-vous')->live()->columnSpanFull(),
                CheckboxList::make('appointment_days')->label('Jours')->columns(4)->columnSpanFull()->visible($enabled)->required()
                    ->options([1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche']),
                TimePicker::make('appointment_start')->label('De')->seconds(false)->visible($enabled)->required(),
                TimePicker::make('appointment_end')->label('À')->seconds(false)->visible($enabled)->required()->after('appointment_start'),
                Select::make('appointment_minutes')->label('Durée')->visible($enabled)->required()
                    ->options([15 => '15 minutes', 30 => '30 minutes', 45 => '45 minutes', 60 => '1 heure', 90 => '1 h 30', 120 => '2 heures']),
            ]),
            Section::make('Autres informations')->schema([
                Textarea::make('faq')->label('Questions fréquentes et consignes')->rows(6)->maxLength(5000)
                    ->placeholder("Délai de livraison : le jour même avant 14 h.\nRetours : ..."),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Enregistrer')->submit('save')])]),
        ]);
    }

    public function save(ActivityLogger $logger): void
    {
        $data = $this->form->getState();
        foreach (['delivery_zones', 'services'] as $list) {
            $data[$list] = array_values($data[$list] ?? []);
        }
        // Les champs masqués (rendez-vous désactivés) gardent leur valeur enregistrée.
        BusinessProfile::save(array_replace(BusinessProfile::load()->all(), $data));
        $logger->log('customer_agent.updated');

        Notification::make()->success()->title('Agent mis à jour')->send();
    }
}
