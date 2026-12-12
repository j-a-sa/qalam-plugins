<?php

namespace QalamStore\Filament\Resources\Products\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use QalamStore\Filament\Resources\Products\ProductResource;
use QalamStore\ProductCsv;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        $t = fn (string $key, array $replace = []) => __('qalam-store::messages.'.$key, $replace);

        return [
            Action::make('exportCsv')->label($t('export_csv'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => ProductCsv::export()),
            Action::make('importCsv')->label($t('import_csv'))->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->modalDescription($t('import_csv_help', ['columns' => implode(', ', ProductCsv::COLUMNS)]))
                ->schema([
                    FileUpload::make('file')->label($t('csv_file'))->disk('local')->directory('qalam-store/imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->maxSize(4096)->required(),
                ])
                ->action(function (array $data) use ($t) {
                    $path = (string) $data['file'];

                    try {
                        $result = ProductCsv::import(Storage::disk('local')->path($path));
                    } finally {
                        Storage::disk('local')->delete($path);
                    }

                    Notification::make()->title($t('import_done', $result))->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
