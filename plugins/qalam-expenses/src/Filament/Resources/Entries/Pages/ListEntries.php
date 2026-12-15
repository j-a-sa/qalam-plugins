<?php

namespace QalamExpenses\Filament\Resources\Entries\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamExpenses\Filament\Pages\Report;
use QalamExpenses\Filament\Resources\Entries\EntryResource;

class ListEntries extends ListRecords
{
    protected static string $resource = EntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('report')->label(EntryResource::t('report'))->icon('heroicon-o-chart-bar')->color('gray')->url(fn () => Report::getUrl()),
            CreateAction::make(),
        ];
    }
}
