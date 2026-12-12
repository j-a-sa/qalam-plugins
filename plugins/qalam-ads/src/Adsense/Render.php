<?php

namespace QalamAds\Adsense;

final class Render
{
    public static function active(): bool
    {
        return Config::publisher() !== null && ! Config::excluded('/'.request()->path());
    }

    public static function unit(?string $key): string
    {
        $unit = $key ? Config::unit($key) : null;
        $publisher = Config::publisher();

        if (! $unit || ! $publisher || ! self::active()) {
            return '';
        }

        $format = in_array($unit['format'] ?? 'auto', ['auto', 'fluid', 'in-article', 'rectangle', 'horizontal', 'vertical'], true) ? ($unit['format'] ?? 'auto') : 'auto';
        $attrs = [
            'class' => 'adsbygoogle',
            'style' => 'display:block'.($format === 'in-article' ? ';text-align:center' : ''),
            'data-ad-client' => 'ca-'.$publisher,
            'data-ad-slot' => (string) $unit['slot'],
        ];

        if ($format === 'in-article') {
            $attrs['data-ad-layout'] = 'in-article';
            $attrs['data-ad-format'] = 'fluid';
        } elseif ($format === 'fluid') {
            $attrs['data-ad-format'] = 'fluid';

            if (! empty($unit['layout_key'])) {
                $attrs['data-ad-layout-key'] = (string) $unit['layout_key'];
            }
        } else {
            $attrs['data-ad-format'] = $format;
            $attrs['data-full-width-responsive'] = 'true';
        }

        $html = '<ins';

        foreach ($attrs as $name => $value) {
            $html .= ' '.$name.'="'.e($value).'"';
        }

        return '<div class="qalam-adsense">'.$html.'></ins><script>(adsbygoogle = window.adsbygoogle || []).push({});</script></div>';
    }

    public static function zone(string $zone): string
    {
        return self::unit((string) (Config::get()['zones'][$zone] ?? ''));
    }
}
