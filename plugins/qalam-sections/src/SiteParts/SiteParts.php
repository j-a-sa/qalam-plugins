<?php

namespace QalamSections\SiteParts;

use App\Core\Settings\Settings;
use App\Plugins\Hooks;
use QalamSections\DisplayRules\Rules;
use QalamSections\Patterns\Pattern;
use QalamSections\Patterns\Patterns;
use QalamSections\Section;

/**
 * A saved section used as the site header or footer, for every language or one language. Themes
 * send their header and footer through the theme.region.header / theme.region.footer filters;
 * with nothing chosen (or the chosen section missing or empty) the theme's own output is kept.
 */
final class SiteParts
{
    public const KEY = 'qalam-sections.site';

    public const PARTS = ['header', 'footer'];

    public const ALL = 'all';

    /** @return array{header: array<string, int>, footer: array<string, int>} */
    public static function settings(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);
        $stored = is_array($stored) ? $stored : [];
        $result = [];

        foreach (self::PARTS as $part) {
            $result[$part] = [];

            foreach ((array) ($stored[$part] ?? []) as $locale => $id) {
                if (is_string($locale) && ($locale === self::ALL || preg_match('/^[a-z]{2}(?:[-_][A-Za-z]{2,4})?$/', $locale)) && (int) $id > 0) {
                    $result[$part][$locale] = (int) $id;
                }
            }
        }

        return $result;
    }

    public static function save(array $values): void
    {
        $clean = [];

        foreach (self::PARTS as $part) {
            foreach ((array) ($values[$part] ?? []) as $locale => $id) {
                if (is_string($locale) && (int) $id > 0) {
                    $clean[$part][$locale] = (int) $id;
                }
            }
        }

        app(Settings::class)->set(self::KEY, $clean);
    }

    /** The saved section chosen for a part in a language: the language's own choice, else the one for every language. */
    public static function chosen(string $part, ?string $locale = null): int
    {
        $choices = self::settings()[$part] ?? [];

        return $choices[$locale ?? app()->getLocale()] ?? $choices[self::ALL] ?? 0;
    }

    /** True when this page shows a chosen saved section as its header or footer (so the section stylesheet is needed). */
    public static function active(): bool
    {
        $ids = array_filter(array_map(fn (string $part) => self::chosen($part), self::PARTS));

        return $ids !== [] && Pattern::query()->whereKey($ids)->exists();
    }

    /** theme.region.* filter: the chosen saved section in place of the theme's header or footer. */
    public static function replace(string $part, string $html): string
    {
        $id = in_array($part, self::PARTS, true) ? self::chosen($part) : 0;

        if ($id < 1) {
            return $html;
        }

        $content = self::render($id);

        if (trim($content) === '') {
            return $html;
        }

        $tag = $part === 'header' ? 'header' : 'footer';

        return '<'.$tag.' class="qs-site-'.$part.'">'.$content.'</'.$tag.'>'."\n";
    }

    /** The saved section with every plugin's blocks (content.blocks), but none of the post-only filters such as ads or access gates. */
    public static function render(int $id): string
    {
        $html = Rules::expand(Patterns::render($id));

        $html = Section::localize((string) Hooks::applyTypedFilters('string|Stringable', 'content.blocks', $html));

        return Section::track($html);
    }
}
