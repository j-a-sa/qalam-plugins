<?php

namespace QalamCompanyProfile;

use App\Core\Settings\Settings;

final class Config
{
    public const KEY = 'plugin.qalam-company-profile';

    public const ORIENTATIONS = ['portrait', 'landscape'];

    public const DESIGNS = ['modern', 'classic', 'minimal', 'curves', 'side', 'heritage', 'bold', 'luxury', 'soft', 'tech'];

    public const ACCESS = ['public', 'users', 'off'];

    /** How the profile opens on screen: a page-turning book or a scrolling list of pages. */
    public const VIEWERS = ['book', 'pages'];

    /** Section types in the order they are offered in the admin. */
    public const SECTIONS = ['toc', 'about', 'vision', 'services', 'stats', 'page', 'text', 'portfolio', 'testimonials', 'clients', 'team', 'posts', 'legal', 'contact'];

    /** How a section meets the previous one: share its page when short, always turn the page, or always continue. */
    public const BREAKS = ['auto', 'always', 'continue'];

    /** Reads a section's "new_page" setting, "auto" unless it names another break. */
    public static function pageBreak(mixed $value): string
    {
        return in_array($value, self::BREAKS, true) ? $value : 'auto';
    }

    public static function defaults(): array
    {
        return [
            'company_name' => '',
            'slogan' => '',
            'edition' => '',
            'logo' => null,
            'cover_logo' => null,
            'cover_image' => null,
            'language' => '',
            'orientation' => 'portrait',
            'design' => 'modern',
            'viewer' => 'book',
            'use_theme_colors' => true,
            'primary' => '#0f3d3e',
            'accent' => '#F3A73A',
            'page_numbers' => true,
            'back_cover' => true,
            'qr' => true,
            'access' => 'public',
            'footer_link' => false,
            'sections' => [
                ['type' => 'toc', 'data' => []],
                ['type' => 'about', 'data' => ['source' => 'text']],
                ['type' => 'vision', 'data' => []],
                ['type' => 'services', 'data' => ['source' => 'manual']],
                ['type' => 'stats', 'data' => []],
                ['type' => 'portfolio', 'data' => ['limit' => 6]],
                ['type' => 'testimonials', 'data' => ['limit' => 4]],
                ['type' => 'clients', 'data' => []],
                ['type' => 'team', 'data' => []],
                ['type' => 'legal', 'data' => []],
                ['type' => 'contact', 'data' => []],
            ],
        ];
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), $values));
    }
}
