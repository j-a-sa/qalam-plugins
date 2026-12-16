<?php

namespace QalamCrm\Filament\Resources\Contacts\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamCrm\Filament\Resources\Contacts\ContactResource;

class CreateContact extends CreateRecord
{
    protected static string $resource = ContactResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['last_activity_at' => now()];
    }

    protected function getRedirectUrl(): string
    {
        return ContactResource::getUrl('view', ['record' => $this->record]);
    }
}
