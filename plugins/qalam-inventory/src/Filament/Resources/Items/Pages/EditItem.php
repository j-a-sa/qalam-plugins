<?php

namespace QalamInventory\Filament\Resources\Items\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use QalamInventory\Filament\Resources\Items\ItemResource;

class EditItem extends EditRecord
{
    protected static string $resource = ItemResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()->visible(fn () => ! \QalamInventory\Models\PurchaseOrderItem::query()->where('item_id', $this->record->id)->exists())];
    }

    protected function getRedirectUrl(): string
    {
        return ItemResource::getUrl('view', ['record' => $this->record]);
    }
}
