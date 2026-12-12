<?php

namespace QalamSections\Patterns\Resources\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use QalamSections\Patterns\Resources\PatternResource;

class EditPattern extends EditRecord
{
    protected static string $resource = PatternResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
