<?php

namespace QalamCrm\Filament\Resources\Contacts\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use QalamCrm\Filament\Resources\Contacts\ContactResource;

class EditContact extends EditRecord
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return ContactResource::getUrl('view', ['record' => $this->record]);
    }
}
