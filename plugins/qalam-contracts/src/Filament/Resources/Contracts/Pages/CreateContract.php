<?php

namespace QalamContracts\Filament\Resources\Contracts\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamContracts\Filament\Resources\Contracts\ContractResource;

class CreateContract extends CreateRecord
{
    protected static string $resource = ContractResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return ContractResource::getUrl('view', ['record' => $this->record]);
    }
}
