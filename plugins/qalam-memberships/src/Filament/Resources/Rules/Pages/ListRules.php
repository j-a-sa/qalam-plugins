<?php

namespace QalamMemberships\Filament\Resources\Rules\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamMemberships\Filament\Resources\Rules\RuleResource;

class ListRules extends ListRecords
{
    protected static string $resource = RuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
