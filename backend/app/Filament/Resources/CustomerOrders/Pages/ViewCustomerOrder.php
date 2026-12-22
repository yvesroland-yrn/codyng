<?php

namespace App\Filament\Resources\CustomerOrders\Pages;

use App\Filament\Resources\CustomerOrders\CustomerOrderResource;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewCustomerOrder extends ViewRecord
{
    protected static string $resource = CustomerOrderResource::class;

    public function getTitle(): string|Htmlable
    {
        return "Commande {$this->getRecord()->number}";
    }

    protected function getHeaderActions(): array
    {
        return CustomerOrderResource::statusActions();
    }
}
