<?php

namespace QalamInvoice\Filament\Resources\Invoices\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamInvoice\Filament\Resources\Invoices\InvoiceResource;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['customer_country'] = strtoupper((string) ($data['customer_country'] ?? 'SA'));

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->recalculate();
    }

    protected function getRedirectUrl(): string
    {
        return InvoiceResource::getUrl('edit', ['record' => $this->record]);
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return InvoiceResource::businessNotice();
    }
}
