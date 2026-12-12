<?php

namespace QalamStore\Filament\Resources\ShippingZones\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamStore\Filament\Resources\ShippingZones\ShippingZoneResource;

class EditShippingZone extends EditRecord
{
    protected static string $resource = ShippingZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\DeleteAction::make()];
    }
}
