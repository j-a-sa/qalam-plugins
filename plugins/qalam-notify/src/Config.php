<?php

namespace QalamNotify;

use App\Core\Settings\Settings;

final class Config
{
    public const KEY = 'plugin.qalam-notify';

    public const SECRETS = ['unifonic_app_sid', 'taqnyat_token', 'msegat_api_key', 'twilio_token', 'whatsapp_token'];

    public static function defaults(): array
    {
        return [
            'sms_provider' => 'none',
            'sms_sender' => '',
            'unifonic_app_sid' => '',
            'taqnyat_token' => '',
            'msegat_username' => '',
            'msegat_api_key' => '',
            'twilio_sid' => '',
            'twilio_token' => '',
            'twilio_from' => '',
            'whatsapp_phone_id' => '',
            'whatsapp_token' => '',
            'admin_phones' => '',
            'admin_emails' => '',
            'country_code' => '966',
            // Messages one customer number/email can receive per 24 hours (0 = no limit).
            'customer_daily_limit' => 5,
            'customer_site_daily_limit' => 100,
        ];
    }

    /** Settings with the provider secrets decrypted (plain values saved by 1.0.0 are returned as they are). */
    public static function get(): array
    {
        $config = self::stored();

        foreach (self::SECRETS as $secret) {
            $config[$secret] = self::reveal((string) $config[$secret]);
        }

        return $config;
    }

    /** A blank secret keeps the saved one; new secrets are stored encrypted ("enc:" + Crypt). */
    public static function save(array $values): void
    {
        foreach (self::SECRETS as $secret) {
            if (array_key_exists($secret, $values) && trim((string) $values[$secret]) === '') {
                unset($values[$secret]);
            }
        }

        $merged = array_replace(self::stored(), $values);

        foreach (self::SECRETS as $secret) {
            $value = trim((string) $merged[$secret]);
            $merged[$secret] = \App\Core\Security\Secrets::encryptOnce($value);
        }

        app(Settings::class)->set(self::KEY, $merged);
    }

    private static function stored(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    private static function reveal(string $value): string
    {
        return (string) \App\Core\Security\Secrets::decrypt($value);
    }

    public static function phone(?string $value): ?string
    {
        $digits = \App\Core\Documents\Text::digits((string) $value);
        $code = preg_replace('/\D/', '', (string) self::get()['country_code']) ?: '966';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = $code.substr($digits, 1);
        } elseif (strlen($digits) === 9 && $code === '966' && str_starts_with($digits, '5')) {
            $digits = $code.$digits;
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }

    public static function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $value) ?: [])));
    }
}
