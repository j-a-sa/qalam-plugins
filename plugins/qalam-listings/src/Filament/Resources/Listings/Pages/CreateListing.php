<?php

namespace QalamListings\Filament\Resources\Listings\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamListings\Filament\Resources\Listings\ListingResource;

class CreateListing extends CreateRecord
{
    protected static string $resource = ListingResource::class;
}
