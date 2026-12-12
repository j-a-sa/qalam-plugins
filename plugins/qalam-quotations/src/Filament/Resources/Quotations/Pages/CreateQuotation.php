<?php

namespace QalamQuotations\Filament\Resources\Quotations\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use QalamQuotations\Filament\Resources\Quotations\QuotationResource;
use QalamQuotations\Models\Quotation;

class CreateQuotation extends CreateRecord
{
    protected static string $resource = QuotationResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Quotation::createWithNumber($data);
    }

    protected function afterCreate(): void
    {
        $this->record->recalculate();
    }

    protected function getRedirectUrl(): string
    {
        return QuotationResource::getUrl('edit', ['record' => $this->record]);
    }
}
