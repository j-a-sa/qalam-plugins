<?php

namespace QalamBranches\Filament\Resources\Branches\Pages;

use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamBranches\Filament\Resources\Branches\BranchResource;

class ListBranches extends ListRecords
{
    protected static string $resource = BranchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('page')->label(__('qalam-branches::messages.open_page'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => Locales::url('/branches'), shouldOpenInNewTab: true),
            CreateAction::make(),
        ];
    }
}
