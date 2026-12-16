<?php

namespace QalamAbTesting\Filament\Resources\Tests\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamAbTesting\Filament\Resources\Tests\AbTestResource;

class CreateAbTest extends CreateRecord
{
    protected static string $resource = AbTestResource::class;

    protected function getRedirectUrl(): string
    {
        return AbTestResource::getUrl('view', ['record' => $this->record]);
    }
}
