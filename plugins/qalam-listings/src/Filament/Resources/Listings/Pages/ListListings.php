<?php

namespace QalamListings\Filament\Resources\Listings\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamListings\Filament\Resources\Listings\ListingResource;

class ListListings extends ListRecords
{
    protected static string $resource = ListingResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
