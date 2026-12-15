<?php

namespace QalamHr\Filament\Resources;

use QalamHr\Hr;
use UnitEnum;

trait Shared
{
    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-hr::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('qalam-hr::messages.nav');
    }

    public static function canViewAny(): bool
    {
        return Hr::canManage();
    }
}
