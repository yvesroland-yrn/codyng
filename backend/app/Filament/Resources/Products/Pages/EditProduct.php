<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\ActivityLogger;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()->label('Retirer')];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $data + ['last_verified_at' => now()];
    }

    protected function afterSave(): void
    {
        app(ActivityLogger::class)->log('catalog.product_updated', $this->getRecord(), [
            'changes' => array_values(array_diff(array_keys($this->getRecord()->getChanges()), ['updated_at'])),
        ]);
    }
}
