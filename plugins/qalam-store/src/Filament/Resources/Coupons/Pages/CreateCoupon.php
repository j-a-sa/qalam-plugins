<?php

namespace QalamStore\Filament\Resources\Coupons\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamStore\Filament\Resources\Coupons\CouponResource;

class CreateCoupon extends CreateRecord
{
    protected static string $resource = CouponResource::class;
}
