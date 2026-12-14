<?php

namespace QalamJobs\Filament\Resources\Jobs\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamJobs\Filament\Resources\Jobs\JobResource;

class ListJobs extends ListRecords
{
    protected static string $resource = JobResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('page')->label(__('qalam-jobs::messages.open_page'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => \App\Support\Locales::url('/jobs'), shouldOpenInNewTab: true),
            CreateAction::make(),
        ];
    }
}
