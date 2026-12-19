<?php

namespace App\Filament\Resources\Prospects\Pages;

use App\Filament\Resources\Prospects\ProspectResource;
use Filament\Resources\Pages\ListRecords;

class ListProspects extends ListRecords
{
    protected static string $resource = ProspectResource::class;

    public function getSubheading(): ?string
    {
        return 'Les fiches sont créées et mises à jour par les commerciaux dans l\'application mobile.';
    }
}
