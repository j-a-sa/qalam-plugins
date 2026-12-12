<?php

namespace QalamListings\Filament\Resources\Listings\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamListings\Filament\Resources\Listings\ListingResource;

class EditListing extends EditRecord
{
    protected static string $resource = ListingResource::class;
}
