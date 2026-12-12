<?php

namespace QalamInvoice\Filament\Resources\Invoices\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use QalamInvoice\Config;
use QalamInvoice\Filament\Resources\Invoices\InvoiceResource;

class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => InvoiceResource::t($key);

        return [
            InvoiceResource::issueAction()->record(fn () => $this->record),
            Action::make('preview')->label($t('preview'))->icon('heroicon-o-eye')->color('gray')
                ->url(fn () => route('qalam-invoice.print', ['id' => $this->record->id]), shouldOpenInNewTab: true),
            InvoiceResource::duplicateAction()->record(fn () => $this->record)->color('gray'),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['display'] ??= (array) Config::get()['display'];

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['customer_country'] = strtoupper((string) ($data['customer_country'] ?? 'SA'));

        return $data;
    }

    protected function afterSave(): void
    {
        $this->record->recalculate();
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        $notice = InvoiceResource::businessNotice();
        $held = (array) $this->record->zatca_messages;

        if ($held === []) {
            return $notice;
        }

        return new \Illuminate\Support\HtmlString(($notice?->toHtml() ?? '').'<span style="display:block;margin-top:.5rem;padding:.75rem 1rem;border-radius:.5rem;background:rgba(220,38,38,.08)">'.InvoiceResource::messagesHtml($held).'</span>');
    }
}
