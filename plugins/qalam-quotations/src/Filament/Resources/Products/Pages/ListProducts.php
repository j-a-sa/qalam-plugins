<?php

namespace QalamQuotations\Filament\Resources\Products\Pages;

use App\Plugins\PluginManager;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use QalamQuotations\Filament\Resources\Products\ProductResource;
use QalamQuotations\Filament\Resources\Quotations\QuotationResource;
use QalamQuotations\Models\Product;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importStore')->label(QuotationResource::t('import_store'))->icon('heroicon-o-arrow-down-on-square-stack')->color('gray')
                ->visible(fn () => app(PluginManager::class)->isActive('qalam-store'))
                ->requiresConfirmation()
                ->modalDescription(QuotationResource::t('import_store_help'))
                ->action(function () {
                    $count = Product::importFromStore();
                    Notification::make()->title(QuotationResource::t('imported', ['count' => $count]))->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
