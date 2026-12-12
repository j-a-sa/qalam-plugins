<?php

namespace QalamImport\Sources;

use Generator;
use RuntimeException;
use SimpleXMLElement;

final class BloggerXml
{
    public static function items(string $file): Generator
    {
        // Blogger exports never declare a DOCTYPE. Refusing one rules out entity tricks (a tiny file
        // that expands to gigabytes when read); without PARSEHUGE libxml keeps its own size limits.
        $head = (string) @file_get_contents($file, false, null, 0, 65536);

        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $head)) {
            throw new RuntimeException(__('qalam-import::messages.bad_file'));
        }

        $xml = @simplexml_load_file($file, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);

        if (! $xml || $xml->getName() !== 'feed') {
            throw new RuntimeException(__('qalam-import::messages.bad_file'));
        }

        $xml->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
        $comments = [];
        $entries = [];

        foreach ($xml->entry as $entry) {
            $kind = self::kind($entry);

            if ($kind === 'comment') {
                $thr = $entry->children('http://purl.org/syndication/thread/1.0');
                $ref = $thr->{'in-reply-to'} ? (string) $thr->{'in-reply-to'}->attributes()['ref'] : '';
                $comments[$ref][] = [
                    'id' => (string) $entry->id,
                    'parent' => '',
                    'name' => (string) $entry->author->name,
                    'email' => '',
                    'body' => trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br />'], "\n", (string) $entry->content)), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                    'date' => (string) $entry->published,
                ];
            } elseif (in_array($kind, ['post', 'page'], true)) {
                $entries[] = [$kind, $entry];
            }
        }

        foreach ($entries as [$kind, $entry]) {
            yield self::map($kind, $entry, $comments[(string) $entry->id] ?? []);
        }
    }

    private static function kind(SimpleXMLElement $entry): string
    {
        foreach ($entry->category as $category) {
            if ((string) $category['scheme'] === 'http://schemas.google.com/g/2005#kind') {
                return substr((string) $category['term'], strrpos((string) $category['term'], '#') + 1);
            }
        }

        return '';
    }

    private static function map(string $kind, SimpleXMLElement $entry, array $comments): array
    {
        $url = '';

        foreach ($entry->link as $link) {
            if ((string) $link['rel'] === 'alternate') {
                $url = (string) $link['href'];
            }
        }

        $labels = [];

        foreach ($entry->category as $category) {
            if ((string) $category['scheme'] === 'http://www.blogger.com/atom/ns#') {
                $labels[] = ['name' => (string) $category['term'], 'slug' => ''];
            }
        }

        $app = $entry->children('http://purl.org/atom/app#');
        $draft = $app->control && (string) $app->control->draft === 'yes';
        $media = $entry->children('http://search.yahoo.com/mrss/');
        $thumb = $media->thumbnail ? (string) $media->thumbnail->attributes()['url'] : null;
        $slug = $url !== '' ? preg_replace('/\.html$/', '', basename((string) parse_url($url, PHP_URL_PATH))) : '';

        return [
            'type' => $kind,
            'title' => trim((string) $entry->title),
            'slug' => rawurldecode((string) $slug),
            'html' => (string) $entry->content,
            'excerpt' => '',
            'status' => $draft ? 'draft' : 'published',
            'published_at' => (string) $entry->published ?: null,
            'categories' => $kind === 'post' ? $labels : [],
            'tags' => [],
            'image' => $thumb ? preg_replace('~/s\d+(-c)?/~', '/s1600/', $thumb) : null,
            'old_url' => $url,
            'old_id' => (string) $entry->id,
            'comments' => $comments,
        ];
    }
}
