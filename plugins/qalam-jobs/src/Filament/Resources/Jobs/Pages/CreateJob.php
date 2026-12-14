<?php

namespace QalamJobs\Filament\Resources\Jobs\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamJobs\Filament\Resources\Jobs\JobResource;

class CreateJob extends CreateRecord
{
    protected static string $resource = JobResource::class;
}
