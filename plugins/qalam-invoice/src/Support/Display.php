<?php

namespace QalamInvoice\Support;

final class Display
{
    public const KEYS = [
        'logo', 'legal_name', 'cr', 'address', 'contact',
        'customer_contact', 'sku', 'unit', 'hijri', 'amount_words',
        'notes', 'terms', 'bank', 'signature', 'stamp', 'page_numbers',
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
