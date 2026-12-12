<?php

namespace QalamQuotations\Filament\Resources\Quotations\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamQuotations\Filament\Resources\Quotations\QuotationResource;

class ListQuotations extends ListRecords
{
    protected static string $resource = QuotationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
