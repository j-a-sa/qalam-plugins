<?php

namespace QalamExpenses\Filament\Resources;

use QalamExpenses\Expenses;
use UnitEnum;

trait Shared
{
    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-expenses::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('qalam-expenses::messages.nav');
    }

    public static function canViewAny(): bool
    {
        return Expenses::canManage();
    }
}
