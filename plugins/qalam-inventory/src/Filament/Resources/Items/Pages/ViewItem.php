<?php

namespace QalamInventory\Filament\Resources\Items\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use QalamInventory\Filament\Resources\Items\ItemResource;
use QalamInventory\Inventory;

class ViewItem extends ViewRecord
{
    protected static string $resource = ItemResource::class;

    protected string $view = 'qalam-inventory::item';

    public function getTitle(): string
    {
        return (string) $this->record->name;
    }

    public function levels(): Collection
    {
        return Inventory::levels($this->record);
    }

    public function movements(): Collection
    {
        return $this->record->movements()->with(['warehouse:id,name', 'user:id,name'])->limit(50)->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            ItemResource::adjustAction()->record($this->record)->after(fn () => $this->record->refresh()),
            ItemResource::transferAction()->record($this->record)->color('gray'),
            EditAction::make()->color('gray'),
        ];
    }
}
