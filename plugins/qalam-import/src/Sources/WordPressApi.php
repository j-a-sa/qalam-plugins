<?php

namespace QalamImport\Sources;

use Generator;
use QalamImport\SafeHttp;
use RuntimeException;

final class WordPressApi
{
    public static function items(string $site, bool $pages = true): Generator
    {
        $base = rtrim($site, '/').'/wp-json/wp/v2/';

        foreach (array_filter(['posts', $pages ? 'pages' : null]) as $endpoint) {
            for ($page = 1; $page <= 500; $page++) {
                // The site URL is typed by an administrator: same SSRF guard as image downloads.
                $response = SafeHttp::get($base.$endpoint, ['per_page' => 50, 'page' => $page, '_embed' => 1], ['timeout' => 30, 'json' => true]);

                if ($response->status() === 400 && $page > 1) {
                    break;
                }

                if (! $response->ok() || ! is_array($response->json())) {
                    throw new RuntimeException(__('qalam-import::messages.api_failed', ['status' => $response->status()]));
                }

                foreach ($response->json() as $row) {
                    yield self::map($row, $endpoint === 'pages' ? 'page' : 'post');
                }

                if ($page >= (int) $response->header('X-WP-TotalPages')) {
                    break;
                }
            }
        }
    }

    private static function map(array $row, string $type): array
    {
        $terms = collect($row['_embedded']['wp:term'] ?? [])->flatten(1);
        $decode = fn ($v) => html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return [
            'type' => $type,
            'title' => $decode($row['title']['rendered'] ?? ''),
            'slug' => rawurldecode((string) ($row['slug'] ?? '')),
            'html' => (string) ($row['content']['rendered'] ?? ''),
            'excerpt' => trim($decode(strip_tags((string) ($row['excerpt']['rendered'] ?? '')))),
            'status' => 'published',
            'published_at' => isset($row['date_gmt']) ? $row['date_gmt'].' UTC' : null,
            'categories' => $terms->where('taxonomy', 'category')->map(fn ($t) => ['name' => $decode($t['name']), 'slug' => rawurldecode((string) $t['slug'])])->values()->all(),
            'tags' => $terms->where('taxonomy', 'post_tag')->map(fn ($t) => ['name' => $decode($t['name']), 'slug' => rawurldecode((string) $t['slug'])])->values()->all(),
            'image' => $row['_embedded']['wp:featuredmedia'][0]['source_url'] ?? null,
            'old_url' => (string) ($row['link'] ?? ''),
            'old_id' => (string) ($row['id'] ?? ''),
            'comments' => [],
        ];
    }
}
