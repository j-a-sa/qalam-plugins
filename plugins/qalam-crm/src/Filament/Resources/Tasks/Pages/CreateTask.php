<?php

namespace QalamCrm\Filament\Resources\Tasks\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamCrm\Filament\Resources\Tasks\TaskResource;

class CreateTask extends CreateRecord
{
    protected static string $resource = TaskResource::class;

    protected function getRedirectUrl(): string
    {
        return TaskResource::getUrl('index');
    }
}
