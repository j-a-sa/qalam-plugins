<?php

namespace QalamCrm\Filament\Resources\Contacts\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamCrm\Filament\Pages\Pipeline;
use QalamCrm\Filament\Resources\Contacts\ContactResource;

class ListContacts extends ListRecords
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pipeline')->label(__('qalam-crm::messages.pipeline'))->icon('heroicon-o-funnel')->color('gray')->url(fn () => Pipeline::getUrl()),
            CreateAction::make(),
        ];
    }
}
