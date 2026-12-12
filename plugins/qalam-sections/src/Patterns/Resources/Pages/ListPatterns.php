<?php

namespace QalamSections\Patterns\Resources\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamSections\Patterns\Resources\PatternResource;

class ListPatterns extends ListRecords
{
    protected static string $resource = PatternResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
