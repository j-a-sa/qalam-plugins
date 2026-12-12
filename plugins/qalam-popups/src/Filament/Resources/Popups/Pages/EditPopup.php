<?php

namespace QalamPopups\Filament\Resources\Popups\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamPopups\Filament\Resources\Popups\PopupResource;

class EditPopup extends EditRecord
{
    protected static string $resource = PopupResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['texts'] = array_replace_recursive((array) ($this->getRecord()->texts ?? []), (array) ($data['texts'] ?? []));

        return $data;
    }
}
