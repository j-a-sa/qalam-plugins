<?php

namespace QalamExpenses\Filament\Resources\Entries\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use QalamExpenses\Expenses;
use QalamExpenses\Filament\Resources\Entries\EntryResource;

class EditEntry extends EditRecord
{
    protected static string $resource = EntryResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return Expenses::withVat($data);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return EntryResource::getUrl('index');
    }
}
