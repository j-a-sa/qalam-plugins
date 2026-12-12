<?php

namespace QalamPopups\Filament\Resources\Popups\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamPopups\Filament\Resources\Popups\PopupResource;

class ListPopups extends ListRecords
{
    protected static string $resource = PopupResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
