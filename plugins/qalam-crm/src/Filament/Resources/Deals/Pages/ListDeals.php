<?php

namespace QalamCrm\Filament\Resources\Deals\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamCrm\Filament\Pages\Pipeline;
use QalamCrm\Filament\Resources\Deals\DealResource;

class ListDeals extends ListRecords
{
    protected static string $resource = DealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pipeline')->label(__('qalam-crm::messages.pipeline'))->icon('heroicon-o-funnel')->color('gray')->url(fn () => Pipeline::getUrl()),
            CreateAction::make(),
        ];
    }
}
