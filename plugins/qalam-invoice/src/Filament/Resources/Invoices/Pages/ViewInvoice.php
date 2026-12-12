<?php

namespace QalamInvoice\Filament\Resources\Invoices\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use QalamInvoice\Filament\Resources\Invoices\InvoiceResource;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    public function getTitle(): string
    {
        return $this->record->displayNumber();
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => InvoiceResource::t($key);

        return [
            Action::make('print')->label($t('print'))->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('qalam-invoice.print', ['id' => $this->record->id, 'autoprint' => 1]), shouldOpenInNewTab: true),
            Action::make('pdf')->label($t('download_pdf'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->url(fn () => route('qalam-invoice.pdf', ['id' => $this->record->id])),
            Action::make('xml')->label($t('download_xml'))->icon('heroicon-o-code-bracket')->color('gray')
                ->visible(fn () => filled($this->record->xml))
                ->url(fn () => route('qalam-invoice.xml', ['id' => $this->record->id])),
            Action::make('customer_link')->label($t('customer_link'))->icon('heroicon-o-link')->color('gray')
                ->visible(fn () => filled($this->record->public_token) && \QalamInvoice\Mailer::shareable($this->record))
                ->url(fn () => route('qalam-invoice.public', ['token' => $this->record->public_token]), shouldOpenInNewTab: true),
            InvoiceResource::submitAction()->record(fn () => $this->record),
            InvoiceResource::emailAction()->record(fn () => $this->record),
            InvoiceResource::adjustmentAction('credit')->record(fn () => $this->record)->color('gray'),
            InvoiceResource::adjustmentAction('debit')->record(fn () => $this->record)->color('gray'),
            InvoiceResource::duplicateAction()->record(fn () => $this->record)->color('gray'),
        ];
    }
}
