<?php

namespace QalamSections;

/**
 * Per-section styling and entrance animation. Every value is checked against a fixed list (or a
 * strict hex colour) and becomes a class or a scoped CSS custom property on the section wrapper,
 * so no text typed by an editor ever reaches the page as CSS. A section without these settings
 * gets no extra classes or properties.
 */
final class Style
{
    public const HEADING_SIZES = ['sm', 'md', 'lg', 'xl'];

    public const TEXT_SIZES = ['sm', 'md', 'lg'];

    public const ALIGNS = ['start', 'center', 'end'];

    public const FONTS = ['theme', 'arabic', 'serif', 'sans'];

    public const GRADIENTS = ['down', 'end', 'diagonal'];

    public const OVERLAY_OPACITY = [10, 20, 30, 40, 50, 60, 70, 80, 90];

    public const WIDTHS = ['narrow', 'normal', 'wide', 'full'];

    public const PADDING = ['none', 'sm', 'md', 'lg', 'xl'];

    public const RADII = ['none', 'sm', 'md', 'lg'];

    public const BORDERS = ['none', 'thin', 'accent'];

    public const SHADOWS = ['none', 'sm', 'md', 'lg'];

    public const ANIMATIONS = ['none', 'fade', 'up', 'start', 'zoom'];

    public const DELAYS = [0, 150, 300, 500, 800];

    public const HEX_RULE = '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/';

    public const KEYS = [
        'heading_size', 'text_size', 'text_align', 'heading_font',
        'text_color', 'accent_color', 'gradient_to', 'gradient_direction', 'bg_image', 'overlay_color', 'overlay_opacity',
        'content_width', 'padding', 'radius', 'border', 'shadow',
        'animation', 'animation_delay',
    ];

    public static function hex(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match(self::HEX_RULE, $value) ? strtolower($value) : null;
    }

    public static function pick(array $c, string $key, array $allowed): ?string
    {
        $value = $c[$key] ?? null;

        if (is_int($value)) {
            $value = (string) $value;
        }

        return is_string($value) && in_array($value, array_map('strval', $allowed), true) ? $value : null;
    }

    /** Background picture as a CSS url() value: only http(s) or site paths, every unusual character percent-encoded. */
    public static function imageUrl(array $c): ?string
    {
        $raw = $c['bg_image'] ?? null;
        $raw = trim((string) (is_array($raw) ? reset($raw) : $raw));

        if ($raw === '' || (str_contains($raw, ':') && ! preg_match('#^https?://#i', $raw))) {
            return null;
        }

        $url = Section::image($raw);

        if ($url === null || ! preg_match('#^(https?://|/(?!/))#i', $url)) {
            return null;
        }

        $url = (string) preg_replace_callback('/[^A-Za-z0-9\-._~:\/?#\[\]@!$&*+,=%]/', fn (array $m) => rawurlencode($m[0]), $url);

        return "url('".$url."')";
    }

    /** True when the section paints its own backdrop (gradient or picture), so it gets inner padding like a coloured one. */
    public static function fills(array $c): bool
    {
        return self::hex($c['gradient_to'] ?? null) !== null || self::imageUrl($c) !== null;
    }

    public static function animated(array $c): bool
    {
        return in_array(self::pick($c, 'animation', self::ANIMATIONS), ['fade', 'up', 'start', 'zoom'], true);
    }

    public static function classes(array $c): string
    {
        $classes = [];

        $heading = self::pick($c, 'heading_size', self::HEADING_SIZES);
        $classes[] = $heading && $heading !== 'md' ? 'qs-hs-'.$heading : null;

        $text = self::pick($c, 'text_size', self::TEXT_SIZES);
        $classes[] = $text && $text !== 'md' ? 'qs-ts-'.$text : null;

        $align = self::pick($c, 'text_align', self::ALIGNS);
        $classes[] = $align ? 'qs-ta-'.$align : null;

        $font = self::pick($c, 'heading_font', self::FONTS);
        $classes[] = $font && $font !== 'theme' ? 'qs-hf-'.$font : null;

        $classes[] = self::hex($c['text_color'] ?? null) ? 'qs-tc' : null;

        if (self::hex($c['gradient_to'] ?? null)) {
            $direction = self::pick($c, 'gradient_direction', self::GRADIENTS);
            $classes[] = 'qs-grad';
            $classes[] = $direction && $direction !== 'down' ? 'qs-grad-'.$direction : null;
        }

        $classes[] = self::imageUrl($c) ? 'qs-img' : null;
        $classes[] = self::hex($c['overlay_color'] ?? null) ? 'qs-ov' : null;

        $width = self::pick($c, 'content_width', self::WIDTHS);
        $classes[] = $width && $width !== 'normal' ? 'qs-w-'.$width : null;

        $padding = self::pick($c, 'padding', self::PADDING);
        $classes[] = $padding ? 'qs-pad-'.$padding : null;

        $radius = self::pick($c, 'radius', self::RADII);
        $classes[] = $radius && $radius !== 'md' ? 'qs-r-'.$radius : null;

        $border = self::pick($c, 'border', self::BORDERS);
        $shadow = self::pick($c, 'shadow', self::SHADOWS);
        $classes[] = $border && $border !== 'none' ? 'qs-b-'.$border : null;
        $classes[] = $shadow && $shadow !== 'none' ? 'qs-sh-'.$shadow : null;
        $classes[] = ($border && $border !== 'none') || ($shadow && $shadow !== 'none') ? 'qs-boxed' : null;

        if (self::animated($c)) {
            $delay = self::pick($c, 'animation_delay', self::DELAYS);
            $classes[] = 'qs-anim qs-anim-'.self::pick($c, 'animation', self::ANIMATIONS);
            $classes[] = $delay && $delay !== '0' ? 'qs-d-'.$delay : null;
        }

        return implode(' ', array_filter($classes));
    }

    /** Scoped custom properties for the wrapper's style attribute, each ending in a semicolon; empty when nothing is set. */
    public static function variables(array $c): string
    {
        $vars = [];

        foreach (['text_color' => '--qs-text', 'accent_color' => '--qs-accent', 'gradient_to' => '--qs-bg2'] as $key => $property) {
            if ($color = self::hex($c[$key] ?? null)) {
                $vars[] = $property.':'.$color;
            }
        }

        if ($image = self::imageUrl($c)) {
            $vars[] = '--qs-img:'.$image;
        }

        if ($overlay = self::hex($c['overlay_color'] ?? null)) {
            $opacity = self::pick($c, 'overlay_opacity', self::OVERLAY_OPACITY) ?? '50';
            $vars[] = '--qs-ov:'.$overlay;
            $vars[] = '--qs-ovo:'.rtrim(rtrim(number_format(((int) $opacity) / 100, 2, '.', ''), '0'), '.');
        }

        return $vars === [] ? '' : implode(';', $vars).';';
    }
}
