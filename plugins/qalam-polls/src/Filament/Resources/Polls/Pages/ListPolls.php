<?php

namespace QalamPolls\Filament\Resources\Polls\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamPolls\Filament\Resources\Polls\PollResource;

class ListPolls extends ListRecords
{
    protected static string $resource = PollResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
