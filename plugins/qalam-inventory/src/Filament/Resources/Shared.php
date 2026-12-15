<?php

namespace QalamInventory\Filament\Resources;

use UnitEnum;

trait Shared
{
    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-inventory::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('qalam-inventory::messages.nav');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('sales.manage');
    }
}
