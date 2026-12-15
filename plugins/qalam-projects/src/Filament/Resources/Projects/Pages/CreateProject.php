<?php

namespace QalamProjects\Filament\Resources\Projects\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamProjects\Filament\Resources\Projects\ProjectResource;

class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getRedirectUrl(): string
    {
        return ProjectResource::getUrl('view', ['record' => $this->record]);
    }
}
