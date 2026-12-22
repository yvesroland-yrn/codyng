<?php

namespace App\Filament\Resources\InboxChannels\Pages;

use App\Filament\Resources\InboxChannels\InboxChannelResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateInboxChannel extends CreateRecord
{
    protected static string $resource = InboxChannelResource::class;

    protected static ?string $title = 'Ajouter un canal';

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ['user_id' => auth()->id()] + $data;
    }

    protected function afterCreate(): void
    {
        InboxChannelResource::connect($this->getRecord());
    }

    protected function getCreatedNotification(): ?Notification
    {
        return null;
    }

    protected function getRedirectUrl(): string
    {
        return InboxChannelResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
