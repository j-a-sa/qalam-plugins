<?php

namespace QalamAiAssistant\Agent;

use App\Core\Content\ContentRenderer;
use App\Models\Media;
use App\Plugins\PluginManager;
use QalamAiAssistant\Ai;
use QalamAiAssistant\Tools;

/**
 * Turns the sections the model wrote for one page into editor nodes: Qalam Page Sections blocks when
 * that plugin is active, plain rich text when it is not. Nothing the model sends is trusted. Every
 * field is picked by name, stripped of HTML and cut to the length the block's own form allows; links
 * are kept only when they are relative, an anchor, or an http(s), mailto: or tel: address the admin
 * gave in the approved plan; images come only from the media library; phone numbers and email
 * addresses that are not in the approved plan become marked placeholders.
 */
final class Sections
{
    public const TYPES = ['hero', 'features', 'steps', 'icon-list', 'text', 'faq', 'cta'];

    public const MAX = 8;

    public const MAX_FAQS = 10;

    public const PLACEHOLDER = '/\[\[\s*([^\[\]\r\n]{1,120}?)\s*\]\]/u';

    public const FAQ_BLOCK = 'qalam-faq';

    private const LINK = '#^(https?://|/(?!/)|\#|mailto:|tel:)#i';

    private const CARD_LINK = '#^(https?://|/(?!/)|\#)#i';

    private const LABELS = [
        'ar' => ['phone' => 'رقم الهاتف', 'email' => 'البريد الإلكتروني'],
        'en' => ['phone' => 'phone number', 'email' => 'email address'],
    ];

    private array $todo = [];

    private array $faqs = [];

    private bool $faqPlaced = false;

    private readonly array $blocks;

    private readonly string $known;

    private readonly string $knownNumbers;

    /**
     * @param  string  $known  the approved plan as text: contact details and web addresses found in it are kept
     * @param  array<string, string>  $links  page key => relative URL, for links written as "page:key"
     * @param  list<string>|null  $blocks  editor block ids that may be used (null: the active ones)
     */
    public function __construct(
        private readonly string $locale,
        string $known = '',
        private readonly array $links = [],
        private readonly ?string $faqGroup = null,
        ?array $blocks = null,
    ) {
        $this->blocks = $blocks ?? self::blockIds();
        $this->known = mb_strtolower($known);
        $this->knownNumbers = (string) preg_replace('/(?<=\d)[\s\-().]+(?=\d)/', '', self::latinDigits($known));
    }

    /** @return list<string> ids of the editor blocks the build may use; empty without Qalam Page Sections */
    public static function blockIds(): array
    {
        $plugins = app(PluginManager::class);

        if (! $plugins->isActive('qalam-sections')) {
            return [];
        }

        $ids = [];

        foreach ($plugins->editorBlocks() as $block) {
            if (is_string($block) && method_exists($block, 'getId')) {
                $ids[] = (string) $block::getId();
            }
        }

        return $ids;
    }

    /** True when the document renders through the same renderer a saved page uses. */
    public static function renders(array $document): bool
    {
        return trim((string) app(ContentRenderer::class)->tryRender($document)) !== '';
    }

    /** @return list<array> top-level editor nodes */
    public function nodes(mixed $sections): array
    {
        $nodes = [];

        foreach (array_slice(array_values(array_filter(is_array($sections) ? $sections : [], 'is_array')), 0, self::MAX) as $section) {
            $made = match (is_string($section['type'] ?? null) ? $section['type'] : '') {
                'hero' => $this->hero($section),
                'features' => $this->cards($section, 'features', 12, 100),
                'steps' => $this->cards($section, 'steps', 8, 100),
                'icon-list' => $this->cards($section, 'icon-list', 20, 120),
                'text' => $this->prose($section),
                'faq' => $this->faq($section),
                'cta' => $this->cta($section),
                default => [],
            };

            array_push($nodes, ...$made);
        }

        return $nodes;
    }

    /** @return list<string> the marked placeholders left in the text, without the brackets */
    public function todo(): array
    {
        return array_values(array_unique($this->todo));
    }

    /** @return list<array{question: string, answer: string}> questions to store for the page's FAQ block */
    public function faqs(): array
    {
        return array_slice($this->faqs, 0, self::MAX_FAQS);
    }

    public function text(mixed $value, int $max, bool $multiline = false): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $text = mb_scrub((string) $value, 'UTF-8');
        $text = strip_tags(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
        $text = $multiline
            ? (string) preg_replace(["/\r\n?/", '/[^\S\n]+/u', "/\n{3,}/"], ["\n", ' ', "\n\n"], $text)
            : (string) preg_replace('/\s+/u', ' ', $text);
        $text = $this->scrub(trim($text));

        if (mb_strlen($text) > $max) {
            $text = rtrim((string) preg_replace('/\[\[(?:(?!\]\]).)*$/us', '', mb_substr($text, 0, $max)));
        }

        if (preg_match_all(self::PLACEHOLDER, $text, $found)) {
            array_push($this->todo, ...array_map('trim', $found[1]));
        }

        return $text;
    }

    public function link(mixed $value, bool $card = false): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $url = trim((string) $value);

        if (preg_match('/^page:([a-z0-9\-]{1,40})\z/', $url, $m)) {
            return $this->links[$m[1]] ?? null;
        }

        if ($url === '' || mb_strlen($url) > 500 || preg_match('/[\s<>"\'`\\\\\x00-\x1F\x7F]/u', $url) || ! preg_match($card ? self::CARD_LINK : self::LINK, $url)) {
            return null;
        }

        if (preg_match('#^https?://#i', $url)) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $own = strtolower((string) parse_url(url('/'), PHP_URL_HOST));

            return $host !== '' && ($host === $own || $this->knows($host)) ? $url : null;
        }

        if (preg_match('#^mailto:([^?]+)#i', $url, $m)) {
            return $this->knows($m[1]) ? $url : null;
        }

        if (preg_match('#^tel:(.+)\z#i', $url, $m)) {
            return $this->knowsNumber($m[1]) ? $url : null;
        }

        return $url;
    }

    private function hero(array $s): array
    {
        $heading = $this->text($s['heading'] ?? null, 160);

        if ($heading === '') {
            return [];
        }

        $text = $this->text($s['text'] ?? null, 600, true);
        $buttons = $this->buttons($s);

        if (! $this->has('qalam-section-hero')) {
            return $this->rich('<h2>'.e($heading).'</h2>'.self::paragraphs($text).self::buttonsHtml($buttons));
        }

        $image = $this->image($s['image'] ?? null);

        return [$this->block('hero', [
            'eyebrow' => $this->text($s['eyebrow'] ?? null, 80),
            'heading' => $heading,
            'text' => $text,
            ...$buttons,
            'image' => $image,
            'layout' => $image !== null && in_array($s['layout'] ?? null, ['split', 'cover'], true) ? $s['layout'] : 'center',
        ])];
    }

    private function cta(array $s): array
    {
        $heading = $this->text($s['heading'] ?? null, 160);

        if ($heading === '') {
            return [];
        }

        $text = $this->text($s['text'] ?? null, 500, true);
        $buttons = $this->buttons($s);

        if (! $this->has('qalam-section-cta')) {
            return $this->rich('<h2>'.e($heading).'</h2>'.self::paragraphs($text).self::buttonsHtml($buttons));
        }

        return [$this->block('cta', ['heading' => $heading, 'text' => $text, ...$buttons])];
    }

    /** Features, steps and icon lists: a heading, an intro and titled items. */
    private function cards(array $s, string $name, int $maxItems, int $titleLength): array
    {
        $heading = $this->text($s['heading'] ?? null, 160);
        $intro = $this->text($s['intro'] ?? null, 400, true);
        $items = [];

        foreach (array_slice(array_values(array_filter(is_array($s['items'] ?? null) ? $s['items'] : [], 'is_array')), 0, $maxItems) as $item) {
            $title = $this->text($item['title'] ?? null, $titleLength);

            if ($title === '') {
                continue;
            }

            $items[] = array_filter([
                'icon' => match ($name) {
                    'features' => $this->text($item['icon'] ?? null, 8),
                    'icon-list' => $this->icon($item['icon'] ?? null),
                    default => null,
                },
                'title' => $title,
                'text' => $this->text($item['text'] ?? null, 400, true),
                'url' => $name === 'steps' ? null : $this->link($item['url'] ?? null, $name === 'features'),
            ], fn ($value) => $value !== null && $value !== '');
        }

        if ($items === []) {
            return [];
        }

        if ($this->has('qalam-section-'.$name)) {
            $columns = (int) ($s['columns'] ?? 0);

            return [$this->block($name, [
                'heading' => $heading,
                'intro' => $intro,
                'columns' => match ($name) {
                    'features' => in_array($columns, [2, 3, 4], true) ? $columns : (count($items) % 3 === 0 ? 3 : 2),
                    'icon-list' => in_array($columns, [1, 2, 3], true) ? $columns : 1,
                    default => null,
                },
                'items' => $items,
            ])];
        }

        $tag = $name === 'steps' ? 'ol' : 'ul';
        $list = implode('', array_map(function (array $item): string {
            $title = isset($item['url']) ? '<a href="'.e($item['url']).'">'.e($item['title']).'</a>' : e($item['title']);

            return '<li><strong>'.$title.'</strong>'.(isset($item['text']) ? '<br>'.self::lines($item['text']) : '').'</li>';
        }, $items));

        return $this->rich(($heading !== '' ? '<h2>'.e($heading).'</h2>' : '').self::paragraphs($intro).'<'.$tag.'>'.$list.'</'.$tag.'>');
    }

    private function prose(array $s): array
    {
        $heading = $this->text($s['heading'] ?? null, 160);
        $body = $this->text($s['body'] ?? $s['text'] ?? null, 4000, true);
        $bullets = is_array($s['bullets'] ?? null) ? $s['bullets'] : preg_split('/\R/u', is_scalar($s['bullets'] ?? null) ? (string) $s['bullets'] : '');
        $bullets = array_slice(array_values(array_filter(array_map(fn ($line) => $this->text($line, 300), (array) $bullets), fn (string $line) => $line !== '')), 0, 12);

        if ($heading === '' && $body === '' && $bullets === []) {
            return [];
        }

        return $this->rich(
            ($heading !== '' ? '<h2>'.e($heading).'</h2>' : '')
            .self::paragraphs($body)
            .($bullets !== [] ? '<ul>'.implode('', array_map(fn (string $line) => '<li>'.e($line).'</li>', $bullets)).'</ul>' : '')
        );
    }

    private function faq(array $s): array
    {
        $heading = $this->text($s['heading'] ?? null, 160);
        $items = [];

        foreach (array_slice(array_values(array_filter(is_array($s['items'] ?? null) ? $s['items'] : [], 'is_array')), 0, self::MAX_FAQS) as $item) {
            $question = $this->text($item['question'] ?? $item['title'] ?? null, 500);
            $answer = $this->text($item['answer'] ?? $item['text'] ?? null, 2000, true);

            if ($question !== '' && $answer !== '') {
                $items[] = ['question' => $question, 'answer' => $answer];
            }
        }

        if ($items === []) {
            return [];
        }

        $title = $heading !== '' ? '<h2>'.e($heading).'</h2>' : '';

        if ($this->faqGroup === null || ! $this->has(self::FAQ_BLOCK)) {
            return $this->rich($title.implode('', array_map(fn (array $item) => '<h3>'.e($item['question']).'</h3>'.self::paragraphs($item['answer']), $items)));
        }

        array_push($this->faqs, ...$items);

        if ($this->faqPlaced) {
            return [];
        }

        $this->faqPlaced = true;

        return [...($title !== '' ? $this->rich($title) : []), ['type' => 'customBlock', 'attrs' => ['id' => self::FAQ_BLOCK, 'config' => ['group' => $this->faqGroup]]]];
    }

    /** @return array<string, string> the primary and secondary button; a button needs both a label and a link that is allowed */
    private function buttons(array $s): array
    {
        $buttons = [];

        foreach (['primary', 'secondary'] as $prefix) {
            $label = $this->text($s[$prefix.'_label'] ?? null, 60);
            $url = $this->link($s[$prefix.'_url'] ?? null);

            if ($label !== '' && $url !== null) {
                $buttons[$prefix.'_label'] = $label;
                $buttons[$prefix.'_url'] = $url;
            }
        }

        return $buttons;
    }

    private static function buttonsHtml(array $buttons): string
    {
        $links = [];

        foreach (['primary', 'secondary'] as $prefix) {
            if (isset($buttons[$prefix.'_url'])) {
                $links[] = '<a href="'.e($buttons[$prefix.'_url']).'">'.e($buttons[$prefix.'_label']).'</a>';
            }
        }

        return $links !== [] ? '<p>'.implode(' · ', $links).'</p>' : '';
    }

    private function image(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $media = Media::query()->find((int) $value);

        return $media && $media->isImage() && $media->disk === 'uploads' && ! str_contains((string) $media->path, '..') ? (string) $media->path : null;
    }

    private function icon(mixed $value): string
    {
        $icons = class_exists(\QalamSections\Icons::class) ? array_keys(\QalamSections\Icons::ALL) : [];

        return is_string($value) && in_array($value, $icons, true) ? $value : 'check';
    }

    private function has(string $id): bool
    {
        return in_array($id, $this->blocks, true);
    }

    private function block(string $name, array $config): array
    {
        return ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-'.$name, 'config' => array_filter($config, fn ($value) => $value !== null && $value !== '' && $value !== [])]];
    }

    private function rich(string $html): array
    {
        $html = Ai::html($html);

        return $html === '' ? [] : array_values(array_filter((array) (Tools::document($html)['content'] ?? []), 'is_array'));
    }

    private static function paragraphs(string $text): string
    {
        $blocks = array_filter(array_map('trim', preg_split('/\n\s*\n/u', $text) ?: []), fn (string $block) => $block !== '');

        return implode('', array_map(fn (string $block) => '<p>'.self::lines($block).'</p>', $blocks));
    }

    private static function lines(string $text): string
    {
        return str_replace("\n", '<br>', e(trim($text)));
    }

    /** Email addresses and phone-like numbers the admin did not give become marked placeholders. */
    private function scrub(string $text): string
    {
        $text = (string) preg_replace_callback(
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
            fn (array $m) => $this->knows($m[0]) ? $m[0] : $this->placeholder('email'),
            $text,
        );

        return (string) preg_replace_callback(
            '/\+?[\d٠-٩](?:[\s\-().]{0,2}[\d٠-٩]){8,}/u',
            fn (array $m) => $this->knowsNumber($m[0]) ? $m[0] : $this->placeholder('phone'),
            $text,
        );
    }

    private function placeholder(string $kind): string
    {
        return '[['.(self::LABELS[$this->locale] ?? self::LABELS['en'])[$kind].']]';
    }

    private function knows(string $value): bool
    {
        $value = mb_strtolower(trim($value));

        return $value !== '' && str_contains($this->known, $value);
    }

    private function knowsNumber(string $value): bool
    {
        $digits = (string) preg_replace('/\D+/', '', self::latinDigits($value));

        return strlen($digits) >= 5 && str_contains($this->knownNumbers, $digits);
    }

    private static function latinDigits(string $text): string
    {
        return strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    }
}
