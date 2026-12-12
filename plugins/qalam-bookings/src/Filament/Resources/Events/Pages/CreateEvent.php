<?php

namespace QalamBookings\Filament\Resources\Events\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamBookings\Filament\Resources\Events\EventResource;

class CreateEvent extends CreateRecord
{
    protected static string $resource = EventResource::class;
}
