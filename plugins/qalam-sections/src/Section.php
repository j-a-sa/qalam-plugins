<?php

namespace QalamSections;

use Illuminate\Support\Facades\Storage;
use QalamSections\DisplayRules\Rules;

final class Section
{
    public const MARKER = 'data-qalam-section';

    public const SPACING = ['none', 'sm', 'md', 'lg'];

    public const CSS_CLASS_RULE = '/^[A-Za-z0-9_\- ]*$/';

    public static function url(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' && preg_match('#^(https?://|/(?!/)|\#|mailto:|tel:)#i', $value) ? $value : null;
    }

    /**
     * Link for clickable cards: only http(s), site-relative (/...) and #anchor URLs.
     */
    public static function cardUrl(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' && preg_match('#^(https?://[^\s]+|/(?!/)[^\s]*|\#[^\s]*)$#i', $value) ? $value : null;
    }

    /**
     * Anchor id for a section: lowercase, spaces become dashes, only [a-z0-9-] kept, no edge dashes.
     */
    public static function anchor(mixed $value): ?string
    {
        $value = strtolower(trim((string) $value));
        $value = preg_replace('/[\s_]+/', '-', $value);
        $value = preg_replace('/[^a-z0-9-]/', '', (string) $value);
        $value = trim((string) preg_replace('/-{2,}/', '-', (string) $value), '-');

        return $value !== '' ? $value : null;
    }

    public static function idAttribute(array $c): string
    {
        $anchor = self::anchor($c['anchor'] ?? null);

        return $anchor ? 'id="'.e($anchor).'" ' : '';
    }

    public static function webUrl(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('#^https?://[^\s<>"\'`]+$#i', $value) ? $value : null;
    }

    public static function str(mixed $value, int $max = 500): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, max(0, $max)) : '';
    }

    public static function strings(array $c, array $caps): array
    {
        foreach ($caps + ['anchor' => 60, 'background' => 40] as $key => $max) {
            if (array_key_exists($key, $c)) {
                $c[$key] = self::str($c[$key], $max);
            }
        }

        if (array_key_exists('bg_image', $c)) {
            $c['bg_image'] = self::path($c['bg_image']);
        }

        return $c;
    }

    public static function path(mixed $value): string
    {
        return self::str(is_array($value) ? reset($value) : $value, 500);
    }

    public static function digits(string|int $value): string
    {
        return Blocks\CountdownBlock::digits((string) $value, Blocks\CountdownBlock::arabicDigits());
    }

    public static function initials(mixed $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)), array_slice($words, 0, 2)));
    }

    public static function label(string $key, ?int $number = null): string
    {
        return '__qs:'.$key.($number !== null ? ':'.$number : '').'__';
    }

    public static function localize(string $html): string
    {
        if (! str_contains($html, '__qs:')) {
            return $html;
        }

        return (string) preg_replace_callback('/__qs:([a-z][a-z_.]*)(?::([0-9]{1,3}))?__/', function (array $m) {
            $key = 'qalam-sections::messages.'.$m[1];
            $text = trans()->has($key) ? __($key, isset($m[2]) ? ['stars' => self::digits($m[2]), 'max' => self::digits(5)] : []) : null;

            return is_string($text) ? e($text) : $m[0];
        }, $html);
    }

    public static function domId(string $prefix, mixed $seed): string
    {
        static $seen = [];

        $base = $prefix.'-'.substr(md5((string) json_encode($seed)), 0, 8);
        $seen[$base] = ($seen[$base] ?? 0) + 1;

        return $seen[$base] > 1 ? $base.'-'.$seen[$base] : $base;
    }

    public static function color(mixed $value, ?string $fallback = null): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^#[0-9a-fA-F]{3,8}$|^rgba?\(\s*[\d.]+%?\s*,\s*[\d.]+%?\s*,\s*[\d.]+%?\s*(,\s*[\d.]+\s*)?\)$/', $value) ? $value : $fallback;
    }

    public static function image(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        $value = trim((string) $value);

        if ($value === '' || str_contains($value, '..')) {
            return null;
        }

        if (preg_match('#^https?://#i', $value)) {
            return $value;
        }

        return Storage::disk('uploads')->url(ltrim($value, '/'));
    }

    public static function images(mixed $value): array
    {
        return array_values(array_filter(array_map(fn ($v) => self::image($v), array_values((array) $value))));
    }

    public static function lines(mixed $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $value) ?: [])));
    }

    public static function text(mixed $value): string
    {
        return str_replace(["\r\n", "\r", "\n"], '<br>', e(trim((string) $value)));
    }

    /**
     * Plain text as escaped paragraphs: a blank line starts a new paragraph, a single line break stays a <br>.
     */
    public static function paragraphs(mixed $value): string
    {
        $blocks = array_filter(array_map('trim', preg_split('/\R\s*\R/', trim((string) $value)) ?: []), fn (string $block) => $block !== '');

        return implode('', array_map(fn (string $block) => '<p>'.self::text($block).'</p>', $blocks));
    }

    public static function video(mixed $value): ?string
    {
        $url = trim((string) $value);

        if (preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1].'?rel=0';
        }

        if (preg_match('#vimeo\.com/(?:video/)?(\d{6,12})#', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1].'?dnt=1';
        }

        return null;
    }

    public static function wrapper(array $c, string $name, string $extra = '', ?string $image = null): string
    {
        $background = self::color($c['background'] ?? null);
        $style = trim(($background ? '--qs-bg:'.$background.';' : '').($image ? "background-image:url('".str_replace(['"', "'", '(', ')', '\\', ' '], ['', '', '', '', '', '%20'], $image)."')" : ''));
        $variables = Style::variables($c);
        $style = $variables === '' ? $style : ($style === '' || str_ends_with($style, ';') ? $style : $style.';').$variables;
        $filled = $background || Style::fills($c);
        $classes = trim('qs qs-'.$name.' '.(($c['tone'] ?? 'dark') === 'light' ? 'qs-light' : '').' '.(! empty($c['full_width']) ? 'qs-full' : '').' '.($filled ? 'qs-filled' : '').' '.$extra.' '.Style::classes($c).' '.self::spacingClasses($c).' '.self::visibilityClasses($c));

        return self::idAttribute($c).'class="'.e(preg_replace('/\s+/', ' ', $classes)).'" '.self::MARKER.'="'.e($name).'"'.(Style::animated($c) ? ' data-qs-anim' : '').($style !== '' ? ' style="'.e($style).'"' : '');
    }

    /**
     * Space above and below a section. Medium (the default) adds no class, so older sections look the same.
     */
    public static function spacingClasses(array $c): string
    {
        $classes = [];

        foreach (['top', 'bottom'] as $side) {
            $value = $c['spacing_'.$side] ?? 'md';

            if (is_string($value) && $value !== 'md' && in_array($value, self::SPACING, true)) {
                $classes[] = 'qs-'.$side.'-'.$value;
            }
        }

        return implode(' ', $classes);
    }

    /**
     * Device hiding (the same classes and breakpoints as display rules) plus the editor's own CSS classes.
     */
    public static function visibilityClasses(array $c): string
    {
        $classes = [];

        foreach (Rules::DEVICES as $device) {
            if (! empty($c['hide_'.$device])) {
                $classes[] = 'qdr-hide-'.$device;
            }
        }

        return trim(implode(' ', $classes).' '.self::cssClasses($c['css_class'] ?? null));
    }

    /**
     * Custom class names: only [A-Za-z0-9_-] tokens are kept, at most ten.
     */
    public static function cssClasses(mixed $value): string
    {
        $tokens = preg_split('/\s+/', trim(is_string($value) ? $value : '')) ?: [];
        $tokens = array_filter($tokens, fn (string $token) => $token !== '' && strlen($token) <= 60 && preg_match('/^[A-Za-z0-9_-]+$/', $token));

        return implode(' ', array_slice(array_values(array_unique($tokens)), 0, 10));
    }

    public static function render(string $view, array $config): string
    {
        return view('qalam-sections::sections.'.$view, ['c' => $config])->render();
    }

    public static function styles(): string
    {
        return view('qalam-sections::styles')->render();
    }

    /**
     * post.content filter: notes that this request shows sections so the stylesheet goes into
     * <head> (see headTags). The content itself never carries a <style> element.
     */
    public static function track(string $html): string
    {
        if (str_contains($html, self::MARKER)) {
            request()->attributes->set('qalam-sections.used', true);
        }

        if (preg_match('/data-qs-(tabs|countdown|menu|acc|slider|ba|dismiss)\b/', $html)) {
            request()->attributes->set('qalam-sections.script', true);
        }

        if (str_contains($html, 'data-qs-anim')) {
            request()->attributes->set('qalam-sections.anim', true);
        }

        return $html;
    }

    public static function used(): bool
    {
        return (bool) request()->attributes->get('qalam-sections.used', false);
    }

    /** head.tags filter: the section stylesheet, once, only on pages that contain sections. */
    public static function headTags(string $tags): string
    {
        if ((! self::used() && ! SiteParts\SiteParts::active()) || str_contains($tags, 'id="qalam-sections-css"')) {
            return $tags;
        }

        return $tags.self::styles()."\n";
    }

    /**
     * theme.body_end filter: the small script for tabs, countdowns and site menus, and the entrance
     * animation script, each once and only on pages that use them.
     */
    public static function bodyScripts(string $html): string
    {
        if (request()->attributes->get('qalam-sections.script', false) && ! str_contains($html, 'id="qalam-sections-js"')) {
            $html .= view('qalam-sections::scripts')->render();
        }

        if (request()->attributes->get('qalam-sections.anim', false) && ! str_contains($html, 'id="qalam-sections-anim-js"')) {
            $html .= view('qalam-sections::animate')->render();
        }

        return $html;
    }
}
