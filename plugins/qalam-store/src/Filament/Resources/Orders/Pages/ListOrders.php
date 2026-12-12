<?php

namespace QalamStore\Filament\Resources\Orders\Pages;

use Filament\Resources\Pages\ListRecords;
use QalamStore\Filament\Resources\Orders\OrderResource;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;
}
