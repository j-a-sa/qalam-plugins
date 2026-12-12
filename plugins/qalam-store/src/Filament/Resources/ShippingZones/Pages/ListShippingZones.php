<?php

namespace QalamStore\Filament\Resources\ShippingZones\Pages;

use Filament\Resources\Pages\ListRecords;
use QalamStore\Filament\Resources\ShippingZones\ShippingZoneResource;

class ListShippingZones extends ListRecords
{
    protected static string $resource = ShippingZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }
}
