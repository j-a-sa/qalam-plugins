<?php

namespace QalamAds\Filament\Resources\Ads\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamAds\Filament\Resources\Ads\AdResource;

class ListAds extends ListRecords
{
    protected static string $resource = AdResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
