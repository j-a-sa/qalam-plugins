<?php

namespace QalamInventory\Filament\Resources\Items\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamInventory\Filament\Resources\Items\ItemResource;

class CreateItem extends CreateRecord
{
    protected static string $resource = ItemResource::class;

    protected function getRedirectUrl(): string
    {
        return ItemResource::getUrl('view', ['record' => $this->record]);
    }
}
