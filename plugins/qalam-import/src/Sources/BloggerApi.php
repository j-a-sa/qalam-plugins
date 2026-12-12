<?php

namespace QalamImport\Sources;

use Generator;
use QalamImport\SafeHttp;
use RuntimeException;

final class BloggerApi
{
    public static function items(string $site, bool $pages = true): Generator
    {
        $base = rtrim($site, '/');

        foreach (array_filter(['posts' => 'post', 'pages' => $pages ? 'page' : null]) as $feed => $type) {
            for ($start = 1; $start < 20000; $start += 150) {
                // The blog URL is typed by an administrator: same SSRF guard as image downloads.
                $response = SafeHttp::get($base.'/feeds/'.$feed.'/default', ['alt' => 'json', 'max-results' => 150, 'start-index' => $start], ['timeout' => 30]);

                if (! $response->ok()) {
                    throw new RuntimeException(__('qalam-import::messages.api_failed', ['status' => $response->status()]));
                }

                $entries = (array) $response->json('feed.entry', []);

                foreach ($entries as $entry) {
                    yield self::map($entry, $type);
                }

                if (count($entries) < 150) {
                    break;
                }
            }
        }
    }

    private static function map(array $entry, string $type): array
    {
        $url = collect($entry['link'] ?? [])->firstWhere('rel', 'alternate')['href'] ?? '';
        $thumb = $entry['media$thumbnail']['url'] ?? null;

        return [
            'type' => $type,
            'title' => (string) ($entry['title']['$t'] ?? ''),
            'slug' => rawurldecode((string) preg_replace('/\.html$/', '', basename((string) parse_url($url, PHP_URL_PATH)))),
            'html' => (string) ($entry['content']['$t'] ?? $entry['summary']['$t'] ?? ''),
            'excerpt' => '',
            'status' => 'published',
            'published_at' => $entry['published']['$t'] ?? null,
            'categories' => $type === 'post' ? array_map(fn ($c) => ['name' => (string) $c['term'], 'slug' => ''], $entry['category'] ?? []) : [],
            'tags' => [],
            'image' => $thumb ? preg_replace('~/s\d+(-c)?/~', '/s1600/', $thumb) : null,
            'old_url' => (string) $url,
            'old_id' => (string) ($entry['id']['$t'] ?? ''),
            'comments' => [],
        ];
    }
}
