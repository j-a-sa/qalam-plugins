<?php

namespace QalamAbTesting\Filament\Resources\Tests\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamAbTesting\Filament\Resources\Tests\AbTestResource;

class ListAbTests extends ListRecords
{
    protected static string $resource = AbTestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function getSubheading(): ?string
    {
        return AbTestResource::t('intro');
    }
}
