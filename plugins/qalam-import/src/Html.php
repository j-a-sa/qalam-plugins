<?php

namespace QalamImport;

final class Html
{
    public static function clean(string $html): string
    {
        $blocks = (bool) preg_match('/<!--\s*wp:/u', $html);
        $html = preg_replace('/<!--\s*\/?wp:[^>]*-->/u', '', $html) ?? $html;
        $html = preg_replace('~<figure\b[^>]*wp-block-embed[^>]*>\s*<div\b[^>]*>\s*(https?://[^\s<"\']+)\s*</div>(?:\s*<figcaption\b[^>]*>.*?</figcaption>)?\s*</figure>~isu', '<p><a href="$1">$1</a></p>', $html) ?? $html;
        $html = preg_replace('/<!--\s*nextpage\s*-->/iu', "\n\n<hr>\n\n", $html) ?? $html;
        $html = preg_replace('/<!--\s*more\b[^>]*-->/iu', "\n\n", $html) ?? $html;
        $html = preg_replace_callback('/\[caption[^\]]*\](.*?)\[\/caption\]/us', fn ($m) => self::caption($m[1]), $html) ?? $html;
        $html = preg_replace('~<figcaption\b[^>]*>(.*?)</figcaption>~isu', "\n\n<p><em>$1</em></p>\n\n", $html) ?? $html;
        $html = preg_replace('~</?figure\b[^>]*>~iu', "\n\n", $html) ?? $html;
        $html = self::shortcodes($html);
        $html = preg_replace_callback('~<img\b[^>]*>~iu', fn ($m) => self::lazy($m[0]), $html) ?? $html;
        $html = preg_replace_callback('~<iframe\b[^>]*\ssrc=["\']https?://(?:www\.)?(?:youtube(?:-nocookie)?\.com/embed/|youtu\.be/)([\w-]{6,})[^"\']*["\'][^>]*>\s*</iframe>~i', fn ($m) => '<p><a href="https://www.youtube.com/watch?v='.$m[1].'">https://www.youtube.com/watch?v='.$m[1].'</a></p>', $html) ?? $html;
        $html = preg_replace('~<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1>~is', '', $html) ?? $html;
        $html = preg_replace('~\s(on[a-z]+|style|class|id)="[^"]*"~i', '', $html) ?? $html;
        $html = str_replace("\r\n", "\n", trim($html));
        $html = $blocks ? $html : self::autop($html);

        return (string) preg_replace('~<p>(?:\s|&nbsp;|\x{00A0})*</p>~u', '', $html);
    }

    private static function caption(string $inner): string
    {
        if (preg_match('~^(\s*(?:<a\b[^>]*>\s*)?<img\b[^>]*>(?:\s*</a>)?)(.*)$~isu', $inner, $m)) {
            $text = trim($m[2]);

            return "\n\n".trim($m[1]).($text !== '' ? "\n\n<p><em>".$text.'</em></p>' : '')."\n\n";
        }

        return "\n\n".$inner."\n\n";
    }

    private static function shortcodes(string $html): string
    {
        $parts = preg_split('~(<pre\b.*?</pre>|<code\b.*?</code>)~isu', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue;
            }

            preg_match_all('~\[/([a-z][a-z0-9_-]*)\]~u', $part, $closed);

            foreach (array_unique($closed[1]) as $name) {
                $part = preg_replace('~\[/?'.preg_quote($name, '~').'(?:\s[^\]]*)?\]~u', '', $part) ?? $part;
            }

            $part = preg_replace('~\[(?:embed|gallery|audio|video|playlist)\]~u', '', $part) ?? $part;
            $part = preg_replace('~\[[a-z][a-z0-9]*[-_][a-z0-9_-]*(?:\s[^\]]*)?\]~u', '', $part) ?? $part;
            $parts[$i] = preg_replace('~\[[a-z][a-z0-9_-]*\s+[^\]]*=[^\]]*\]~u', '', $part) ?? $part;
        }

        return implode('', $parts);
    }

    private static function lazy(string $tag): string
    {
        if (! preg_match('~\ssrc=["\']data:[^"\']*["\']~i', $tag) || ! preg_match('~\sdata-(?:lazy-)?src=["\'](https?://[^"\']+)["\']~i', $tag, $m)) {
            return $tag;
        }

        return (string) preg_replace('~\ssrc=["\']data:[^"\']*["\']~i', ' src="'.$m[1].'"', $tag, 1);
    }

    public static function autop(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $block = 'p|div|h[1-6]|ul|ol|li|table|thead|tbody|tr|td|th|blockquote|figure|figcaption|pre|hr|section|article|dl|dd|dt';
        $html = preg_replace('~\n(?=<(?:'.$block.')\b)~i', "\n\n", $html) ?? $html;
        $html = preg_replace('~(</(?:'.$block.')>)[ \t]*\n~i', "$1\n\n", $html) ?? $html;
        $chunks = preg_split('/\n\s*\n/', $html) ?: [$html];
        $out = [];

        foreach ($chunks as $chunk) {
            $chunk = trim($chunk);

            if ($chunk === '') {
                continue;
            }

            $out[] = preg_match('~</?(?:'.$block.')\b~i', $chunk) ? $chunk : '<p>'.nl2br($chunk, false).'</p>';
        }

        $html = implode("\n", $out);

        return (string) preg_replace('~<p>\s*</p>~', '', $html);
    }

    public static function images(string $html): array
    {
        preg_match_all('~<img\b[^>]*\ssrc=["\']([^"\']+)["\']~i', $html, $m);

        return array_values(array_unique(array_filter($m[1], fn ($u) => preg_match('~^https?://~i', $u))));
    }

    public static function text(string $html, int $words = 40): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $parts = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_slice($parts, 0, $words)).(count($parts) > $words ? '…' : '');
    }
}
