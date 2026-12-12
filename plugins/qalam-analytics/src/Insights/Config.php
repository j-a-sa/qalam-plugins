<?php

namespace QalamAnalytics\Insights;

use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Crypt;
use Throwable;

final class Config
{
    public const KEY = 'plugin.qalam-analytics-insights';

    public static function defaults(): array
    {
        return [
            'credentials' => '',
            'search_console_site' => '',
            'ga4_property' => '',
            'pagespeed_key' => '',
            'cache_hours' => 6,
        ];
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    public static function save(array $values): void
    {
        $current = self::get();

        if (array_key_exists('credentials', $values)) {
            $json = trim((string) $values['credentials']);
            $values['credentials'] = $json === '' ? $current['credentials'] : Crypt::encryptString($json);
        }

        if (array_key_exists('pagespeed_key', $values) && trim((string) $values['pagespeed_key']) === '') {
            unset($values['pagespeed_key']);
        }

        app(Settings::class)->set(self::KEY, array_replace($current, $values));
    }

    public static function forget(): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), ['credentials' => '']));
    }

    public static function account(): ?array
    {
        $encrypted = self::get()['credentials'];

        if (blank($encrypted)) {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($encrypted), true);
        } catch (Throwable) {
            return null;
        }

        return self::validAccount($data) ? $data : null;
    }

    public static function validAccount(mixed $data): bool
    {
        return is_array($data)
            && ($data['type'] ?? null) === 'service_account'
            && filter_var($data['client_email'] ?? null, FILTER_VALIDATE_EMAIL)
            && str_contains((string) ($data['private_key'] ?? ''), 'PRIVATE KEY');
    }

    public static function property(): ?string
    {
        $value = trim((string) self::get()['ga4_property']);
        $value = preg_replace('/^properties\//', '', $value);

        return preg_match('/^\d{5,15}$/', (string) $value) ? $value : null;
    }

    public static function site(): ?string
    {
        $value = trim((string) self::get()['search_console_site']);

        if (str_starts_with($value, 'sc-domain:')) {
            return strlen($value) > 10 ? $value : null;
        }

        return filter_var($value, FILTER_VALIDATE_URL) ? rtrim($value, '/').'/' : null;
    }

    public static function ttl(): int
    {
        return max(1, min(48, (int) self::get()['cache_hours'])) * 3600;
    }
}
