<?php

namespace QalamStore\Filament\Resources\Coupons\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamStore\Filament\Resources\Coupons\CouponResource;

class EditCoupon extends EditRecord
{
    protected static string $resource = CouponResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\DeleteAction::make()];
    }
}
