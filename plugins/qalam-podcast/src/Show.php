<?php

namespace QalamPodcast;

use App\Core\Settings\SiteIdentity;
use App\Plugins\PluginManager;
use App\Support\Locales;

class Show
{
    public static function get(): array
    {
        $plugin = app(PluginManager::class)->instance('qalam-podcast');
        $setting = fn (string $key, mixed $default = null) => $plugin?->setting($key, $default) ?? $default;
        $cover = (string) $setting('cover', '');
        $language = (string) $setting('language', Locales::default());
        $site = SiteIdentity::title(in_array($language, ['ar', 'en'], true) ? $language : null);

        return [
            'title' => trim((string) $setting('title', '')) ?: $site,
            'description' => trim((string) $setting('description', '')) ?: __('qalam-podcast::messages.default_description', ['site' => $site], $language),
            'author' => trim((string) $setting('author', '')) ?: $site,
            'owner_email' => filter_var($setting('owner_email'), FILTER_VALIDATE_EMAIL) ? (string) $setting('owner_email') : null,
            'cover' => filter_var($cover, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $cover) ? $cover : null,
            'category' => (string) $setting('category', 'Society & Culture'),
            'language' => in_array($language, ['ar', 'en'], true) ? $language : 'ar',
            'type' => $setting('show_type', 'episodic') === 'serial' ? 'serial' : 'episodic',
            'explicit' => (bool) $setting('explicit', false),
            'copyright' => trim((string) $setting('copyright', '')),
            'per_page' => max(1, min(50, (int) $setting('per_page', 12))),
        ];
    }
}
