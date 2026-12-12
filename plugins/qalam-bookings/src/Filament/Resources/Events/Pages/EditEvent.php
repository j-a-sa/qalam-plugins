<?php

namespace QalamBookings\Filament\Resources\Events\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamBookings\Filament\Resources\Events\EventResource;

class EditEvent extends EditRecord
{
    protected static string $resource = EventResource::class;
}
