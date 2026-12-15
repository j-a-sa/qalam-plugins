<?php

namespace QalamContracts\Filament\Resources\Contracts\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use QalamContracts\Contracts;
use QalamContracts\Filament\Resources\Contracts\ContractResource;

class ListContracts extends ListRecords
{
    protected static string $resource = ContractResource::class;

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => ContractResource::t($key);

        return [
            Action::make('from_quotation')->label($t('from_quotation'))->icon('heroicon-o-document-arrow-down')->color('gray')
                ->visible(fn () => app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations'))
                ->schema([
                    Select::make('quotation')->label($t('quotation'))->required()->searchable()->native(false)
                        ->options(fn () => \QalamQuotations\Models\Quotation::query()->whereIn('status', ['draft', 'sent', 'accepted'])->latest('id')->limit(300)->get()
                            ->mapWithKeys(fn ($q) => [$q->id => $q->number.' — '.$q->customer_name])->all()),
                ])
                ->action(function (array $data) {
                    $quotation = \QalamQuotations\Models\Quotation::query()->findOrFail($data['quotation']);

                    return redirect(ContractResource::getUrl('edit', ['record' => Contracts::fromQuotation($quotation, auth()->id())]));
                }),
            CreateAction::make(),
        ];
    }
}
