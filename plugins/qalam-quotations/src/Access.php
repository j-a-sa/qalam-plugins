<?php

namespace QalamQuotations;

final class Access
{
    public static function allowed(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->can('sales.manage');
    }
}
