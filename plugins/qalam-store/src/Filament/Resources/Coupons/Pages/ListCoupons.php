<?php

namespace QalamStore\Filament\Resources\Coupons\Pages;

use Filament\Resources\Pages\ListRecords;
use QalamStore\Filament\Resources\Coupons\CouponResource;

class ListCoupons extends ListRecords
{
    protected static string $resource = CouponResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }
}
