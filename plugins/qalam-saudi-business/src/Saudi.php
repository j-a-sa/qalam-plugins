<?php

namespace QalamSaudiBusiness;

final class Saudi
{
    public static function digits(?string $value): string
    {
        return \App\Core\Documents\Text::digits((string) $value);
    }

    public static function validVat(?string $value): bool
    {
        return (bool) preg_match('/^3\d{13}3$/', self::digits($value));
    }

    public static function validCr(?string $value): bool
    {
        return (bool) preg_match('/^[1-7]\d{9}$/', self::digits($value));
    }

    public static function validPostalCode(?string $value): bool
    {
        return (bool) preg_match('/^\d{5}$/', self::digits($value));
    }

    public static function validShortAddress(?string $value): bool
    {
        return (bool) preg_match('/^[A-Z]{4}\d{4}$/', strtoupper(preg_replace('/\s/', '', (string) $value)));
    }

    public static function businessLink(?string $url): ?string
    {
        $url = trim((string) $url);

        return filter_var($url, FILTER_VALIDATE_URL) && str_starts_with($url, 'https://') ? $url : null;
    }
}
