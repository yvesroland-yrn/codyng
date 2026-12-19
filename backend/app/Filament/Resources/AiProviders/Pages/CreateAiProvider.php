<?php

namespace App\Filament\Resources\AiProviders\Pages;

use App\Filament\Resources\AiProviders\AiProviderResource;
use App\Services\ActivityLogger;
use Filament\Resources\Pages\CreateRecord;

class CreateAiProvider extends CreateRecord
{
    protected static string $resource = AiProviderResource::class;

    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        app(ActivityLogger::class)->log('ai_provider.created', $record, ['name' => $record->name, 'has_api_key' => $record->hasApiKey()]);
    }
}
