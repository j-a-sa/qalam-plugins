<?php

namespace QalamNewsletter\Filament\Resources\Automations\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamNewsletter\Filament\Resources\Automations\AutomationResource;

class ListAutomations extends ListRecords
{
    protected static string $resource = AutomationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
