<?php

namespace QalamDownloads\Filament\Resources\Files\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamDownloads\Filament\Resources\Files\FileResource;

class ListFiles extends ListRecords
{
    protected static string $resource = FileResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
