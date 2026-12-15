<?php

namespace QalamExpenses\Filament\Resources\Entries\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamExpenses\Expenses;
use QalamExpenses\Filament\Resources\Entries\EntryResource;

class CreateEntry extends CreateRecord
{
    protected static string $resource = EntryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return Expenses::withVat($data) + ['created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return EntryResource::getUrl('index');
    }
}
