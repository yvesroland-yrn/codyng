<?php

namespace App\Filament\Resources\InboxChannels\Pages;

use App\Filament\Resources\InboxChannels\InboxChannelResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;

class EditInboxChannel extends EditRecord
{
    protected static string $resource = InboxChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [InboxChannelResource::connectAction(), InboxChannelResource::deleteAction()];
    }

    /** Aucun secret n'est renvoyé vers le navigateur dans le formulaire. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['credentials'] = Arr::except($this->getRecord()->credentials ?? [], [...InboxChannelResource::SECRETS, 'webhook_secret']);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $new = $data['credentials'] ?? [];
        foreach (InboxChannelResource::SECRETS as $key) {
            if (blank($new[$key] ?? null)) {
                unset($new[$key]);
            }
        }
        $data['credentials'] = array_replace($this->getRecord()->credentials ?? [], $new);

        return $data;
    }
}
