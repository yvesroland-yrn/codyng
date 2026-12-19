<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\ActivityLogger;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['currency' => 'XOF', 'last_verified_at' => now()];
    }

    protected function afterCreate(): void
    {
        app(ActivityLogger::class)->log('catalog.product_created', $this->getRecord());
    }
}
