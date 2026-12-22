<?php

namespace App\Filament\Resources\InboxChannels\Pages;

use App\Filament\Resources\InboxChannels\InboxChannelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInboxChannels extends ListRecords
{
    protected static string $resource = InboxChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter un canal')];
    }
}
