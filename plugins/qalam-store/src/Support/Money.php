<?php

namespace QalamStore\Support;

final class Money
{
    /** In the currency set in Qalam Business (SAR for Saudi businesses); whole amounts without decimals. */
    public static function format(int $halalas, ?string $locale = null): string
    {
        return \App\Core\Business\Currency::format($halalas, $locale, null, true);
    }

    public static function fromInput(mixed $value): int
    {
        return (int) round(((float) str_replace([',', '٫'], ['', '.'], strtr((string) $value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']))) * 100);
    }

    public static function decimal(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
    }
}
