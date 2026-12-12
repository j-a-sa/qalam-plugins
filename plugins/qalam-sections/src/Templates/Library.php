<?php

namespace QalamSections\Templates;

use InvalidArgumentException;
use QalamSections\Patterns\Pattern;
use QalamSections\Visual\Document;

final class Library
{
    public const TEMPLATES = [
        'landing' => 'marketing',
        'product-launch' => 'marketing',
        'pricing' => 'marketing',
        'app-download' => 'marketing',
        'about' => 'business',
        'services' => 'business',
        'portfolio' => 'business',
        'contact' => 'business',
        'event' => 'events',
        'coming-soon' => 'events',
        'faq' => 'support',
        'thank-you' => 'support',
    ];

    public const CATEGORIES = ['marketing', 'business', 'events', 'support'];

    public const LOCALES = ['ar', 'en'];

    public const PREFIX = 'builtin:';

    public const BASE = ['tone' => 'dark', 'full_width' => false, 'spacing_top' => 'md', 'spacing_bottom' => 'md'];

    public const SOFT = ['background' => '#f4f6f8', 'full_width' => true, 'padding' => 'lg'];

    public const DARK = ['background' => '#111827', 'tone' => 'light', 'full_width' => true, 'padding' => 'xl'];

    public static function has(mixed $key): bool
    {
        return is_string($key) && array_key_exists($key, self::TEMPLATES);
    }

    public static function keys(?string $category = null): array
    {
        return array_keys($category === null ? self::TEMPLATES : array_filter(self::TEMPLATES, fn (string $c) => $c === $category));
    }

    public static function isCategory(mixed $category): bool
    {
        return is_string($category) && in_array($category, self::CATEGORIES, true);
    }

    public static function category(string $key): ?string
    {
        return self::TEMPLATES[$key] ?? null;
    }

    public static function locale(mixed $locale = null): string
    {
        foreach ([$locale, qalam_setting('general.default_locale', config('app.locale')), config('app.locale')] as $candidate) {
            if (is_string($candidate) && in_array($candidate, self::LOCALES, true)) {
                return $candidate;
            }
        }

        return 'en';
    }

    public static function contentLocale(mixed $locale = null): string
    {
        $locales = array_keys((array) config('qalam.locales'));

        foreach ([$locale, qalam_setting('general.default_locale', config('app.locale')), config('app.locale')] as $candidate) {
            if (is_string($candidate) && in_array($candidate, $locales, true)) {
                return $candidate;
            }
        }

        return (string) config('app.locale');
    }

    public static function fallbackNote(mixed $locale): ?string
    {
        if (! is_string($locale) || in_array($locale, self::LOCALES, true) || ! array_key_exists($locale, (array) config('qalam.locales'))) {
            return null;
        }

        $fallback = self::locale($locale);

        return __('qalam-sections::templates.fallback', ['language' => config('qalam.locales.'.$fallback.'.name', $fallback)]);
    }

    public static function name(string $key, mixed $locale = null): string
    {
        return self::has($key) ? (string) self::text('items.'.$key.'.name', self::locale($locale)) : '';
    }

    public static function description(string $key, mixed $locale = null): string
    {
        return self::has($key) ? (string) self::text('items.'.$key.'.description', self::locale($locale)) : '';
    }

    public static function categoryLabel(string $category, mixed $locale = null): string
    {
        return self::isCategory($category) ? (string) self::text('categories.'.$category, self::locale($locale)) : '';
    }

    public static function content(mixed $key, mixed $locale = null): ?array
    {
        if (! self::has($key)) {
            return null;
        }

        $locale = self::locale($locale);
        $build = require self::path($key);
        $nodes = $build(fn (string $id) => self::text('items.'.$key.'.'.$id, $locale));

        return ['type' => 'doc', 'content' => array_values($nodes)];
    }

    public static function section(string $name, array $config): array
    {
        return Document::block('qalam-section-'.$name, $name === 'spacer' ? $config : $config + self::BASE);
    }

    public static function items(mixed $items, array $extra = []): array
    {
        $rows = [];

        foreach (array_values((array) $items) as $i => $item) {
            $rows[] = ((array) ($extra[$i] ?? [])) + (array) $item;
        }

        return $rows;
    }

    public static function options(mixed $locale = null): array
    {
        $options = [];

        foreach (self::CATEGORIES as $category) {
            $group = [];

            foreach (self::keys($category) as $key) {
                $group[self::PREFIX.$key] = self::name($key, $locale);
            }

            $options[self::categoryLabel($category, $locale)] = $group;
        }

        return $options;
    }

    public static function formOptions(): array
    {
        $options = self::options(app()->getLocale());
        $own = Pattern::templateOptions();

        if ($own !== []) {
            $options[__('qalam-sections::templates.own')] = $own;
        }

        return $options;
    }

    public static function keyFrom(mixed $value): ?string
    {
        if (! is_string($value) || ! str_starts_with($value, self::PREFIX)) {
            return null;
        }

        $key = substr($value, strlen(self::PREFIX));

        return self::has($key) ? $key : null;
    }

    private static function path(string $key): string
    {
        foreach (array_keys(self::TEMPLATES) as $known) {
            if ($known === $key) {
                return dirname(__DIR__, 2).'/resources/templates/'.$known.'.php';
            }
        }

        throw new InvalidArgumentException('Unknown template.');
    }

    private static function text(string $id, string $locale): string|array
    {
        return trans('qalam-sections::templates.'.$id, [], $locale);
    }
}
