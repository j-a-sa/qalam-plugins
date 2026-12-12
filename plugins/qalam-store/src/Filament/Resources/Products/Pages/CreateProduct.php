<?php

namespace QalamStore\Filament\Resources\Products\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamStore\Filament\Resources\Products\ProductResource;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;
}
