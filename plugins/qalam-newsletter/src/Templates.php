<?php

namespace QalamNewsletter;

use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The built-in email layouts. Each one is a full HTML document that follows the message language:
 * lang, dir and text alignment come from the locale, so Arabic reads right to left everywhere.
 */
final class Templates
{
    public const PLAIN = 'plain';

    public const BRANDED = 'branded';

    public const NEWSLETTER = 'newsletter';

    public const ALL = [self::PLAIN, self::BRANDED, self::NEWSLETTER];

    public const FALLBACK_COLOR = '#0f3d3e';

    public function __construct(private Plugin $plugin) {}

    public static function options(): array
    {
        return collect(self::ALL)->mapWithKeys(fn (string $name) => [$name => __('qalam-newsletter::messages.template_'.$name)])->all();
    }

    public static function normalize(?string $template): string
    {
        return in_array($template, self::ALL, true) ? $template : self::BRANDED;
    }

    public function render(string $template, string $locale, string $subject, string $body, ?string $unsubscribe, ?string $preheader = null): string
    {
        $dir = qalam_dir($locale);
        $colors = $this->colors();

        return view('qalam-newsletter::templates.'.self::normalize($template), [
            'subject' => $subject,
            'preheader' => $preheader,
            'body' => $body,
            'site' => SiteIdentity::title($locale) ?: (string) config('app.name'),
            'tagline' => SiteIdentity::tagline($locale),
            'siteUrl' => url('/'),
            'dir' => $dir,
            'align' => $dir === 'rtl' ? 'right' : 'left',
            'locale' => $locale,
            'address' => trim((string) $this->plugin->setting('address')),
            'unsubscribe' => $unsubscribe,
            'color' => $colors['primary'],
            'accent' => $colors['accent'],
            'logo' => $this->logo(),
            'date' => now()->locale($locale)->translatedFormat('j F Y'),
        ])->render();
    }

    /** @return array{primary: string, accent: string} */
    public function colors(): array
    {
        $valid = fn (mixed $value) => is_string($value) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) ? $value : null;
        $tokens = [];

        try {
            $themes = app(ThemeManager::class);
            $tokens = (array) ($themes->tokens($themes->active())['colors'] ?? []);
        } catch (Throwable) {
            $tokens = [];
        }

        $primary = $valid($this->plugin->setting('color')) ?? $valid($tokens['primary'] ?? null) ?? self::FALLBACK_COLOR;

        return ['primary' => $primary, 'accent' => $valid($tokens['accent'] ?? null) ?? $primary];
    }

    public function logo(): ?string
    {
        $path = app(Settings::class)->get('general.logo');

        if (! is_string($path) || $path === '') {
            return null;
        }

        $url = Storage::disk('uploads')->url($path);

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? rtrim(url('/'), '/').$url : $url;
    }
}
