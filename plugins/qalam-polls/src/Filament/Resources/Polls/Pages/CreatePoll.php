<?php

namespace QalamPolls\Filament\Resources\Polls\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamPolls\Filament\Resources\Polls\PollResource;

class CreatePoll extends CreateRecord
{
    protected static string $resource = PollResource::class;
}
