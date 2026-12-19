<?php

namespace App\Filament\Resources\AiProviders\Pages;

use App\Filament\Resources\AiProviders\AiProviderResource;
use App\Models\AiProvider;
use App\Services\ActivityLogger;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAiProvider extends EditRecord
{
    protected static string $resource = AiProviderResource::class;

    protected function getHeaderActions(): array
    {
        return [AiProviderResource::testAction(), DeleteAction::make()];
    }

    /** La clé n'est jamais renvoyée vers le navigateur. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['api_key']);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->data['remove_api_key'] ?? false) {
            $data['api_key'] = null;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var AiProvider $record */
        $record = $this->getRecord();
        $changed = array_keys($record->getChanges());
        app(ActivityLogger::class)->log('ai_provider.updated', $record, [
            'fields' => array_values(array_diff($changed, ['api_key', 'updated_at'])),
            'api_key_changed' => in_array('api_key', $changed, true),
        ]);
        $this->data['remove_api_key'] = false;
    }
}
