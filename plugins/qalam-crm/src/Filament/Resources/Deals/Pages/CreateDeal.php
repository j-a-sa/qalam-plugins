<?php

namespace QalamCrm\Filament\Resources\Deals\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamCrm\Filament\Resources\Deals\DealResource;

class CreateDeal extends CreateRecord
{
    protected static string $resource = DealResource::class;

    protected function getRedirectUrl(): string
    {
        return DealResource::getUrl('index');
    }
}
