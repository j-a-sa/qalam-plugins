<?php

namespace QalamAccessibility;

use App\Models\Post;
use DOMDocument;
use DOMElement;
use DOMXPath;

final class Checker
{
    public const LIMIT = 500;

    public const VAGUE = ['click here', 'here', 'read more', 'more', 'link', 'this', 'اضغط هنا', 'انقر هنا', 'هنا', 'اقرأ المزيد', 'المزيد', 'التفاصيل', 'رابط', 'هذا'];

    /** @return list<array{post: Post, issues: list<array{type: string, detail: string}>}> */
    public static function scan(): array
    {
        $results = [];

        $posts = Post::query()
            ->whereIn('type', [Post::TYPE_POST, Post::TYPE_PAGE])
            ->where('status', Post::PUBLISHED)
            ->latest('published_at')
            ->limit(self::LIMIT)
            ->get(['id', 'type', 'title', 'locale', 'content_html']);

        foreach ($posts as $post) {
            $issues = self::check((string) $post->content_html);

            if ($issues !== []) {
                $results[] = ['post' => $post, 'issues' => $issues];
            }
        }

        usort($results, fn ($a, $b) => count($b['issues']) <=> count($a['issues']));

        return $results;
    }

    /** @return list<array{type: string, detail: string}> */
    public static function check(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        $issues = [];

        foreach ($xpath->query('//img') as $img) {
            if (! $img instanceof DOMElement || $img->getAttribute('role') === 'presentation' || $img->getAttribute('aria-hidden') === 'true') {
                continue;
            }

            if (trim($img->getAttribute('alt')) === '') {
                $issues[] = ['type' => 'img_alt', 'detail' => self::short(basename(parse_url($img->getAttribute('src'), PHP_URL_PATH) ?: ''))];
            }
        }

        $last = 1;

        foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') as $heading) {
            $level = (int) substr($heading->nodeName, 1);
            $text = self::short($heading->textContent);

            if ($level === 1) {
                $issues[] = ['type' => 'extra_h1', 'detail' => $text];
            } elseif ($level > $last + 1) {
                $issues[] = ['type' => 'skipped_heading', 'detail' => 'h'.$last.' → h'.$level.': '.$text];
            }

            if (trim($heading->textContent) === '') {
                $issues[] = ['type' => 'empty_heading', 'detail' => 'h'.$level];
            }

            $last = max(1, $level);
        }

        foreach ($xpath->query('//a[@href]') as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $text = trim(preg_replace('/\s+/u', ' ', $link->textContent) ?? '');
            $label = trim($link->getAttribute('aria-label').' '.$link->getAttribute('title'));
            $alts = '';

            foreach ($xpath->query('.//img', $link) as $img) {
                $alts .= $img instanceof DOMElement ? trim($img->getAttribute('alt')) : '';
            }

            if ($text === '' && $label === '' && $alts === '') {
                $issues[] = ['type' => 'empty_link', 'detail' => self::short($link->getAttribute('href'))];
            } elseif ($label === '' && in_array(mb_strtolower(trim((string) preg_replace('/^[\s.:!،…]+|[\s.:!،…]+$/u', '', $text))), self::VAGUE, true)) {
                $issues[] = ['type' => 'vague_link', 'detail' => $text];
            }
        }

        foreach ($xpath->query('//table') as $table) {
            if ($xpath->query('.//th', $table)->length === 0) {
                $issues[] = ['type' => 'table_headers', 'detail' => self::short($table->textContent)];
            }
        }

        foreach ($xpath->query('//iframe') as $frame) {
            if ($frame instanceof DOMElement && trim($frame->getAttribute('title')) === '') {
                $issues[] = ['type' => 'iframe_title', 'detail' => self::short($frame->getAttribute('src'))];
            }
        }

        return $issues;
    }

    private static function short(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_strlen($text) > 60 ? mb_substr($text, 0, 60).'…' : $text;
    }
}
