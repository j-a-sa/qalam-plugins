<?php

namespace QalamNewsletter;

use App\Plugins\Hooks;
use QalamNewsletter\Models\Tag;

class Signup
{
    public function __construct(private Plugin $plugin) {}

    public function render(string $variant = 'block', ?string $title = null, ?string $text = null, array $tags = []): string
    {
        $locale = app()->getLocale();
        $tags = self::existing($tags);

        return view('qalam-newsletter::signup', [
            'variant' => $variant,
            'title' => $title ?? (string) $this->plugin->setting('title_'.$locale, __('qalam-newsletter::messages.form_title')),
            'text' => $text ?? (string) $this->plugin->setting('text_'.$locale, ''),
            'action' => url('/qalam-newsletter/subscribe'),
            'token' => \App\Core\Security\AntiBot::token(),
            'locale' => $locale,
            'dir' => qalam_dir($locale),
            'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'newsletter'),
            'uid' => 'qn'.substr(md5($variant.microtime()), 0, 6),
            'tags' => $tags,
            'tagsSignature' => $tags === '' ? '' : self::sign($tags),
            'tracking' => Tracking::enabled($this->plugin),
        ])->render();
    }

    public function footer(): string
    {
        return $this->render('footer', tags: self::split((string) $this->plugin->setting('footer_tags', '')));
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-newsletter')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-newsletter="([^"]*)"[^>]*></div>~u', function (array $m) {
            $title = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $tags = preg_match('~data-qalam-newsletter-tags="([^"]*)"~u', $m[0], $t) ? self::split(html_entity_decode($t[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : [];

            return $this->render('block', $title !== '' ? $title : null, null, $tags);
        }, $html);
    }

    public static function sign(string $tags): string
    {
        return hash_hmac('sha256', 'qalam-newsletter-tags|'.$tags, (string) config('app.key'));
    }

    /** @return array<int, int> tag ids from a signed hidden field; anything unsigned or unknown is dropped */
    public static function verifiedTagIds(mixed $tags, mixed $signature): array
    {
        if (! is_string($tags) || $tags === '' || mb_strlen($tags) > 1000 || ! is_string($signature) || ! hash_equals(self::sign($tags), $signature)) {
            return [];
        }

        return Tag::idsFor(self::split($tags));
    }

    /** @return array<int, string> */
    public static function split(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $v) => $v !== ''));
    }

    private static function existing(array $tags): string
    {
        $slugs = array_map(Tag::slugify(...), array_filter(array_map(fn ($v) => trim((string) $v), $tags)));

        if ($slugs === []) {
            return '';
        }

        return Tag::query()->whereIn('slug', $slugs)->orderBy('slug')->pluck('slug')->implode(',');
    }
}
