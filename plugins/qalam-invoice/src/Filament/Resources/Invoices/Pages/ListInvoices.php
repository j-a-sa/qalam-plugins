<?php

namespace QalamInvoice\Filament\Resources\Invoices\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use QalamInvoice\Filament\Resources\Invoices\InvoiceResource;
use QalamInvoice\Models\Invoice;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => InvoiceResource::t($key);

        return [
            Action::make('from_quotation')->label($t('from_quotation'))->icon('heroicon-o-document-arrow-down')->color('gray')
                ->visible(fn () => class_exists(\QalamQuotations\Models\Quotation::class))
                ->schema([
                    Select::make('quotation')->label($t('quotation'))->required()->searchable()->native(false)
                        ->options(fn () => \QalamQuotations\Models\Quotation::query()->latest('id')->limit(300)->get()
                            ->mapWithKeys(fn ($q) => [$q->id => $q->number.' — '.$q->customer_name])->all()),
                ])
                ->action(function (array $data) {
                    $quotation = \QalamQuotations\Models\Quotation::query()->with('items')->findOrFail($data['quotation']);

                    return redirect(InvoiceResource::getUrl('edit', ['record' => Invoice::fromQuotation($quotation)]));
                }),
            CreateAction::make(),
        ];
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return InvoiceResource::businessNotice();
    }
}
