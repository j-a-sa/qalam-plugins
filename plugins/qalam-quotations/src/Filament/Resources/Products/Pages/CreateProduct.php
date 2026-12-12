<?php

namespace QalamQuotations\Filament\Resources\Products\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamQuotations\Filament\Resources\Products\ProductResource;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;
}
