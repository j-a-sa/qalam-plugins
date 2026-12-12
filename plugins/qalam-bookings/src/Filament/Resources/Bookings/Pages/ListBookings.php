<?php

namespace QalamBookings\Filament\Resources\Bookings\Pages;

use Filament\Resources\Pages\ListRecords;
use QalamBookings\Filament\Resources\Bookings\BookingResource;

class ListBookings extends ListRecords
{
    protected static string $resource = BookingResource::class;
}
