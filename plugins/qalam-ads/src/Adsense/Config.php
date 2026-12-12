<?php

namespace QalamAds\Adsense;

use App\Core\Settings\Settings;

final class Config
{
    public const KEY = 'plugin.qalam-ads-adsense';

    public const ZONES = ['top', 'before_content', 'in_content', 'after_content', 'footer'];

    public static function defaults(): array
    {
        return [
            'publisher' => '',
            'auto_ads' => true,
            'units' => [],
            'zones' => array_fill_keys(self::ZONES, ''),
            'in_content_after' => 3,
            'exclude' => '',
            'ads_txt' => true,
            'ads_txt_extra' => '',
        ];
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), $values));
    }

    public static function publisher(): ?string
    {
        $id = strtolower(trim((string) self::get()['publisher']));
        $id = str_starts_with($id, 'ca-') ? substr($id, 3) : $id;

        return preg_match('/^pub-\d{10,20}$/', $id) ? $id : null;
    }

    public static function unit(string $key): ?array
    {
        foreach ((array) self::get()['units'] as $unit) {
            if (is_array($unit) && ($unit['key'] ?? null) === $key && preg_match('/^\d{6,15}$/', (string) ($unit['slot'] ?? ''))) {
                return $unit;
            }
        }

        return null;
    }

    public static function excluded(string $path): bool
    {
        $path = rtrim('/'.ltrim($path, '/'), '/') ?: '/';

        foreach (preg_split('/\r?\n/', (string) self::get()['exclude']) as $pattern) {
            $pattern = trim($pattern);

            if ($pattern !== '' && fnmatch(rtrim('/'.ltrim($pattern, '/'), '/') ?: '/', $path)) {
                return true;
            }
        }

        return false;
    }
}
