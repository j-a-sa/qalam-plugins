<?php

namespace QalamQuotations\Support;

final class Display
{
    public const KEYS = [
        'logo', 'legal_name', 'cr', 'vat', 'address', 'contact',
        'subject', 'customer_vat', 'customer_contact',
        'sku', 'unit', 'discount', 'vat_column',
        'hijri', 'validity', 'amount_words',
        'notes', 'terms', 'bank', 'signature', 'stamp', 'acceptance', 'page_numbers',
    ];

    public const OFF_BY_DEFAULT = ['sku', 'signature', 'stamp'];

    public static function defaults(): array
    {
        return array_values(array_diff(self::KEYS, self::OFF_BY_DEFAULT));
    }

    public static function resolve(?array $selected): array
    {
        $selected = $selected === null ? self::defaults() : array_values(array_intersect((array) $selected, self::KEYS));

        return array_merge(array_fill_keys(self::KEYS, false), array_fill_keys($selected, true));
    }
}
