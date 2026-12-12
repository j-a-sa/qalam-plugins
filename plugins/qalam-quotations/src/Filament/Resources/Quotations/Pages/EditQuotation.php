<?php

namespace QalamQuotations\Filament\Resources\Quotations\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use QalamQuotations\Config;
use QalamQuotations\Filament\Resources\Quotations\QuotationResource;

class EditQuotation extends EditRecord
{
    protected static string $resource = QuotationResource::class;

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => QuotationResource::t($key);

        return [
            Action::make('print')->label($t('print'))->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('qalam-quotations.print', ['id' => $this->record->id, 'autoprint' => 1]), shouldOpenInNewTab: true),
            Action::make('pdf')->label($t('download_pdf'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->url(fn () => route('qalam-quotations.pdf', ['id' => $this->record->id])),
            QuotationResource::emailAction()->record(fn () => $this->record),
            QuotationResource::duplicateAction()->record(fn () => $this->record)->color('gray'),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['display'] ??= (array) Config::get()['display'];

        return $data;
    }

    protected function afterSave(): void
    {
        $this->record->recalculate();
    }
}
