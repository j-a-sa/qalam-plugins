<?php

namespace QalamChat;

use App\Core\Settings\Settings;
use App\Support\Locales;

/** The chat settings ("plugin.qalam-chat"), with the visitor-facing texts stored per language. */
final class Config
{
    public const KEY = 'plugin.qalam-chat';

    /** Texts stored once per language as "{field}_{locale}" (bot_name_ar, greeting_en, …). */
    public const TEXTS = ['bot_name', 'greeting'];

    public const DEFAULT_MODEL = 'claude-haiku-5-5';

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'position' => 'left',
            'color' => '#0f3d3e',
            'ai' => false,
            'model' => self::DEFAULT_MODEL,
            'instructions' => '',
            'notify_email' => '',
            // AI replies allowed per day for the whole site and per visitor IP (0 = no limit).
            'ai_daily_limit' => 300,
            'ai_ip_daily_limit' => 30,
        ];
    }

    /** Decrypts an "enc:" value (the core's format for secret settings); anything else is returned as is. */
    public static function reveal(string $value): string
    {
        return (string) \App\Core\Security\Secrets::decrypt(trim($value));
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);
        $stored = is_array($stored) ? $stored : [];
        unset($stored['api_key']);

        return array_replace(self::defaults(), $stored);
    }

    /** The Anthropic key is no longer kept here: the site has one, under Settings > AI. */
    public static function save(array $values): void
    {
        $merged = array_replace(self::get(), $values);
        unset($merged['api_key']);

        app(Settings::class)->set(self::KEY, $merged);
    }

    public static function defaultLocale(): string
    {
        return Locales::default();
    }

    /**
     * Languages the admin can fill in: the site's enabled languages, default language first.
     *
     * @return array<string, string> code => name
     */
    public static function locales(): array
    {
        return Locales::editable();
    }

    public static function dir(string $code): string
    {
        return (string) (config('qalam.locales.'.$code.'.dir') ?? 'auto');
    }

    /** current locale → default locale → null (the caller then uses its built-in translated default). */
    public static function text(array $source, string $field, ?string $locale = null): ?string
    {
        foreach (array_unique([$locale ?? app()->getLocale(), self::defaultLocale()]) as $code) {
            $value = trim((string) ($source[$field.'_'.$code] ?? ''));

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}
