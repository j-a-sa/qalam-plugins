<?php

namespace QalamChat;

use App\Core\Settings\Settings;
use App\Support\Locales;

final class WhatsappConfig
{
    public const KEY = 'plugin.qalam-chat-whatsapp';

    public const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'position' => 'right',
            'color' => '#25D366',
            'show_on_mobile' => true,
            'show_on_desktop' => true,
            'offline' => 'note',
            'agents' => [],
            'hours_enabled' => false,
            'hours' => collect(self::DAYS)->mapWithKeys(fn ($d) => [$d => ['open' => ! in_array($d, ['fri'], true), 'from' => '09:00', 'to' => '17:00']])->all(),
        ];
    }

    /** Texts stored once per language as "{field}_{locale}". */
    public const TEXTS = ['label', 'greeting', 'message'];

    public const AGENT_TEXTS = ['name', 'role'];

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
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

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), $values));
    }

    public static function phone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '05') && strlen($digits) === 10) {
            $digits = '966'.substr($digits, 1);
        }

        return $digits;
    }

    /**
     * What the WhatsApp contact list shows: active agents with a phone number, texts in the
     * visitor's language, working hours. Null when WhatsApp is off or nobody can be reached.
     */
    public static function widgetData(): ?array
    {
        $config = self::get();
        $agents = collect($config['agents'] ?? [])
            ->filter(fn ($a) => is_array($a) && self::phone((string) ($a['phone'] ?? '')) !== '' && ($a['active'] ?? true))
            ->map(fn ($a) => [
                'name' => (string) self::text($a, 'name'),
                'role' => (string) self::text($a, 'role'),
                'phone' => self::phone((string) $a['phone']),
                'photo' => filter_var($a['photo'] ?? '', FILTER_VALIDATE_URL) ? $a['photo'] : null,
            ])
            ->values()
            ->all();

        if (! $config['enabled'] || $agents === [] || (! $config['show_on_mobile'] && ! $config['show_on_desktop'])) {
            return null;
        }

        return [
            'agents' => $agents,
            'position' => $config['position'] === 'left' ? 'left' : 'right',
            'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $config['color']) ? $config['color'] : '#25D366',
            'label' => (string) self::text($config, 'label'),
            'greeting' => self::text($config, 'greeting') ?? __('qalam-chat::whatsapp.default_greeting'),
            'message' => self::text($config, 'message') ?? __('qalam-chat::whatsapp.default_message'),
            'mobile' => (bool) $config['show_on_mobile'],
            'desktop' => (bool) $config['show_on_desktop'],
            'hours' => $config['hours_enabled'] ? $config['hours'] : null,
            'offline' => in_array($config['offline'], ['note', 'hide'], true) ? $config['offline'] : 'note',
            'timezone' => (string) qalam_setting('datetime.timezone', 'Asia/Riyadh'),
            'dir' => qalam_dir(),
        ];
    }
}
