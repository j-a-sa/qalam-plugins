<?php

namespace QalamCompanyProfile;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Turns a site page's HTML into something that belongs in a printed book: no calls to action,
 * buttons, forms, embeds or full-width web bands, only headings, text, lists and pictures.
 */
final class Printable
{
    /** Landing-page blocks (qalam-sections) that only make sense on a web page. */
    private const DROP_SECTIONS = ['cta', 'video', 'spacer'];

    private const DROP_TAGS = ['form', 'iframe', 'video', 'audio', 'object', 'embed', 'script', 'noscript', 'button', 'input', 'select', 'textarea', 'link', 'template', 'canvas', 'dialog'];

    private const DROP_CLASSES = ['qalam-form-embed', 'qalam-form', 'qs-actions', 'qs-btn', 'qalam-newsletter', 'wp-block-buttons', 'wp-block-button'];

    public static function html(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $errors = libxml_use_internal_errors(true);
        // The XML prolog makes libxml read the markup as UTF-8, so Arabic text survives untouched.
        $doc->loadHTML('<?xml encoding="UTF-8"?><html><body><div id="qcp-printable">'.$html.'</div></body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        $xpath = new DOMXPath($doc);
        $root = $xpath->query('//div[@id="qcp-printable"]')->item(0);

        if (! $root instanceof DOMElement) {
            return '';
        }

        $has = fn (string $class) => 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';
        $queries = [
            './/*['.implode(' or ', array_map(fn ($s) => '@data-qalam-section="'.$s.'"', self::DROP_SECTIONS)).']',
            implode('|', array_map(fn ($tag) => './/'.$tag, self::DROP_TAGS)),
            './/*['.implode(' or ', array_map($has, self::DROP_CLASSES)).' or @role="button"]',
            // Links dressed up as buttons (btn, button, qs-btn-ghost, wp-element-button, ...).
            './/a[contains(@class, "btn") or contains(@class, "button")]',
            // Page styles other than the section blocks' own sheet.
            './/style[not(@id="qalam-sections-css")]',
        ];

        foreach ($queries as $query) {
            self::remove($xpath->query($query, $root));
        }

        foreach (iterator_to_array($xpath->query('.//*[@data-qalam-section]', $root)) as $section) {
            self::flatten($doc, $section);
        }

        foreach (iterator_to_array($xpath->query('.//img', $root)) as $img) {
            // Lazy images may never load in a PDF.
            $img->removeAttribute('loading');
        }

        // Blocks left with nothing to show once their buttons are gone.
        foreach (iterator_to_array($xpath->query('.//*[@data-qalam-section]', $root)) as $section) {
            if (trim($section->textContent) === '' && $xpath->query('.//img', $section)->length === 0) {
                $section->parentNode?->removeChild($section);
            }
        }

        $out = '';

        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    /** Whether cleaned HTML still holds text or a picture (style sheets do not count). */
    public static function hasContent(string $html): bool
    {
        $html = (string) preg_replace('~<style\b[^>]*>.*?</style>~is', '', $html);

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{00A0}") !== ''
            || stripos($html, '<img') !== false;
    }

    /** The first picture in some HTML, for the plain-text fallback. */
    public static function firstImage(string $html): ?string
    {
        if (! preg_match('~<img\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1~is', $html, $m)) {
            return null;
        }

        $src = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('#^(https?://|/)#i', $src) ? $src : null;
    }

    /** A landing-page block on paper: no full-bleed band, no dark backdrop, no cover background. */
    private static function flatten(DOMDocument $doc, DOMElement $section): void
    {
        $classes = preg_split('/\s+/', trim($section->getAttribute('class'))) ?: [];
        $light = in_array('qs-light', $classes, true);
        $cover = in_array('qs-hero-cover', $classes, true);
        $style = $section->getAttribute('style');

        if ($cover && preg_match("~background-image:\s*url\(['\"]?([^'\")]+)~i", $style, $m)) {
            $figure = $doc->createElement('div');
            $figure->setAttribute('class', 'qs-hero-media');
            $img = $doc->createElement('img');
            $img->setAttribute('src', $m[1]);
            $img->setAttribute('alt', '');
            $figure->appendChild($img);
            $section->appendChild($figure);
        }

        $drop = ['qs-full', 'qs-hero-cover'];

        if ($light || $cover) {
            // White text was meant for a dark backdrop; on paper it goes back to ink on white.
            array_push($drop, 'qs-light', 'qs-filled');
            $section->removeAttribute('style');
        } elseif ($style !== '') {
            $kept = preg_replace('~background-image:[^;]*;?~i', '', $style);
            trim((string) $kept) === '' ? $section->removeAttribute('style') : $section->setAttribute('style', (string) $kept);
        }

        $classes = array_values(array_diff($classes, $drop));

        if ($cover) {
            $classes[] = 'qs-hero-center';
        }

        $section->setAttribute('class', implode(' ', $classes));
    }

    private static function remove(iterable $nodes): void
    {
        foreach (is_array($nodes) ? $nodes : iterator_to_array($nodes) as $node) {
            if ($node instanceof DOMNode && $node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }
    }
}
