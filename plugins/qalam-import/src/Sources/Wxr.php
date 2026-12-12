<?php

namespace QalamImport\Sources;

use Generator;
use RuntimeException;
use SimpleXMLElement;
use XMLReader;

final class Wxr
{
    public static function items(string $file): Generator
    {
        $attachments = [];

        foreach (self::nodes($file) as $item) {
            $wp = $item->children('wp', true);

            if ((string) $wp->post_type === 'attachment') {
                $attachments[(string) $wp->post_id] = (string) $wp->attachment_url;
            }
        }

        $authors = self::authors($file);
        $names = [];
        $parents = [];

        foreach (self::terms($file) as $term) {
            if ($term['category']) {
                $names[$term['slug']] = $term['name'];
                $parents[$term['slug']] = $term['parent'];
            }
        }

        foreach (self::nodes($file) as $item) {
            $wp = $item->children('wp', true);
            $type = (string) $wp->post_type;
            $status = (string) $wp->status;

            if (! in_array($type, ['post', 'page'], true) || in_array($status, ['trash', 'auto-draft'], true)) {
                continue;
            }

            $status = $status === 'publish' && trim((string) $wp->post_password) !== '' ? 'private' : $status;
            $categories = [];
            $tags = [];

            foreach ($item->category as $category) {
                $domain = (string) $category['domain'];
                $name = trim((string) $category);

                if ($name === '') {
                    continue;
                }

                if ($domain === 'category') {
                    $categories[] = self::category($name, rawurldecode((string) $category['nicename']), $names, $parents);
                } elseif ($domain === 'post_tag') {
                    $tags[] = ['name' => $name, 'slug' => rawurldecode((string) $category['nicename'])];
                }
            }

            $thumbnail = null;

            foreach ($wp->postmeta as $meta) {
                if ((string) $meta->meta_key === '_thumbnail_id') {
                    $thumbnail = $attachments[(string) $meta->meta_value] ?? null;
                }
            }

            $comments = [];

            foreach ($wp->comment as $comment) {
                if ((string) $comment->comment_approved !== '1' || in_array((string) $comment->comment_type, ['pingback', 'trackback'], true)) {
                    continue;
                }

                $comments[] = [
                    'id' => (string) $comment->comment_id,
                    'parent' => (string) $comment->comment_parent,
                    'name' => (string) $comment->comment_author,
                    'email' => (string) $comment->comment_author_email,
                    'body' => (string) $comment->comment_content,
                    'date' => (string) $comment->comment_date_gmt,
                ];
            }

            $date = (string) $wp->post_date_gmt;
            $date = $date === '' || str_starts_with($date, '0000') ? (string) $wp->post_date : $date;

            yield [
                'type' => $type,
                'title' => html_entity_decode((string) $item->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'slug' => rawurldecode((string) $wp->post_name),
                'html' => (string) $item->children('content', true)->encoded,
                'excerpt' => trim(strip_tags((string) $item->children('excerpt', true)->encoded)),
                'status' => match ($status) { 'publish' => 'published', 'future' => 'scheduled', 'private' => 'private', default => 'draft' },
                'published_at' => $date !== '' && ! str_starts_with($date, '0000') ? $date.' UTC' : null,
                'categories' => $categories,
                'tags' => $tags,
                'image' => $thumbnail,
                'old_url' => (string) $item->link,
                'old_id' => (string) $wp->post_id,
                'comments' => $comments,
                'author' => $authors[trim((string) $item->children('dc', true)->creator)] ?? null,
            ];
        }
    }

    /**
     * WordPress navigation menus: [{name, slug, items: [{id, parent, order, title, kind, object, object_id, url}]}].
     * Category and tag items carry the term slug, looked up from the export's term list.
     */
    public static function menus(string $file): array
    {
        $terms = self::terms($file);
        $menus = [];

        foreach (self::nodes($file) as $item) {
            $wp = $item->children('wp', true);

            if ((string) $wp->post_type !== 'nav_menu_item') {
                continue;
            }

            $menu = null;

            foreach ($item->category as $category) {
                if ((string) $category['domain'] === 'nav_menu') {
                    $menu = ['name' => trim((string) $category), 'slug' => rawurldecode((string) $category['nicename'])];
                }
            }

            if ($menu === null || $menu['slug'] === '') {
                continue;
            }

            $meta = [];

            foreach ($wp->postmeta as $row) {
                $meta[(string) $row->meta_key] = (string) $row->meta_value;
            }

            $object = $meta['_menu_item_object'] ?? '';
            $objectId = $meta['_menu_item_object_id'] ?? '';
            $menus[$menu['slug']] ??= $menu + ['items' => []];
            $menus[$menu['slug']]['items'][] = [
                'id' => (string) $wp->post_id,
                'parent' => (string) ($meta['_menu_item_menu_item_parent'] ?? '0'),
                'order' => (int) $wp->menu_order,
                'title' => html_entity_decode(trim((string) $item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'kind' => $meta['_menu_item_type'] ?? 'custom',
                'object' => $object,
                'object_id' => $objectId,
                'term' => in_array($object, ['category', 'post_tag'], true) ? ($terms[$objectId] ?? null) : null,
                'url' => $meta['_menu_item_url'] ?? '',
            ];
        }

        foreach ($menus as &$menu) {
            usort($menu['items'], fn (array $a, array $b) => $a['order'] <=> $b['order']);
        }

        return array_values($menus);
    }

    private static function category(string $name, string $slug, array $names, array $parents, int $depth = 0): array
    {
        $parent = (string) ($parents[$slug] ?? '');
        $known = $parent !== '' && $parent !== $slug && $depth < 10 && isset($names[$parent]);

        return ['name' => $name, 'slug' => $slug, 'parent' => $known ? self::category($names[$parent], $parent, $names, $parents, $depth + 1) : null];
    }

    /** @return array<string, array{slug: string, name: string, parent: string, category: bool}> term id => term, for categories and tags */
    /** @return array<string, array{login: string, email: string, name: string}> the export's authors by login */
    private static function authors(string $file): array
    {
        $reader = new XMLReader;
        $authors = [];

        if (! @$reader->open($file, null, LIBXML_NONET | LIBXML_COMPACT)) {
            return [];
        }

        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE) {
                break;
            }

            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->name !== 'wp:author') {
                continue;
            }

            $node = @simplexml_load_string('<root xmlns:wp="http://wordpress.org/export/1.2/">'.self::normalize($reader->readOuterXml()).'</root>', SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            $author = $node?->children('wp', true)->children('wp', true);
            $login = trim((string) ($author?->author_login ?? ''));

            if ($login !== '') {
                $authors[$login] = [
                    'login' => $login,
                    'email' => trim((string) $author->author_email),
                    'name' => trim((string) ($author->author_display_name ?: $login)),
                ];
            }
        }

        $reader->close();

        return $authors;
    }

    private static function terms(string $file): array
    {
        $reader = new XMLReader;
        $terms = [];

        if (! @$reader->open($file, null, LIBXML_NONET | LIBXML_COMPACT)) {
            return [];
        }

        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE) {
                break;
            }

            if ($reader->nodeType !== XMLReader::ELEMENT || ! in_array($reader->name, ['wp:category', 'wp:tag'], true)) {
                continue;
            }

            $node = @simplexml_load_string('<root xmlns:wp="http://wordpress.org/export/1.2/">'.self::normalize($reader->readOuterXml()).'</root>', SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            $term = $node?->children('wp', true)->children('wp', true);

            if ($term && (string) $term->term_id !== '') {
                $terms[(string) $term->term_id] = [
                    'slug' => rawurldecode((string) ($term->category_nicename ?: $term->tag_slug)),
                    'name' => (string) ($term->cat_name ?: $term->tag_name),
                    'parent' => rawurldecode((string) $term->category_parent),
                    'category' => $reader->name === 'wp:category',
                ];
            }
        }

        $reader->close();

        return $terms;
    }

    private static function nodes(string $file): Generator
    {
        $reader = new XMLReader;

        if (! @$reader->open($file, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException(__('qalam-import::messages.bad_file'));
        }

        $found = false;

        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE) {
                $reader->close();

                throw new RuntimeException(__('qalam-import::messages.bad_file'));
            }

            if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'item') {
                $xml = $reader->readOuterXml();
                $found = true;
                $node = @simplexml_load_string(
                    '<root xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:dc="http://purl.org/dc/elements/1.1/">'.self::normalize($xml).'</root>',
                    SimpleXMLElement::class,
                    LIBXML_NONET | LIBXML_NOCDATA,
                );

                if ($node && isset($node->item)) {
                    yield $node->item;
                }
            }
        }

        $reader->close();

        if (! $found) {
            throw new RuntimeException(__('qalam-import::messages.bad_file'));
        }
    }

    private static function normalize(string $xml): string
    {
        return (string) preg_replace('~xmlns:(wp|content|excerpt|dc)="[^"]*"~', '', preg_replace('~http://wordpress\.org/export/1\.[01]/~', 'http://wordpress.org/export/1.2/', $xml) ?? $xml);
    }
}
