<?php

namespace QalamSections\Visual;

use InvalidArgumentException;

/**
 * The page's editor document (a TipTap JSON doc) as a list of top-level nodes, with the structure
 * changes the visual editor makes: move, insert, duplicate, remove, hide and replace a block's settings.
 * Every change returns a new Document; the original is left as it was.
 */
final class Document
{
    public const HIDE_KEYS = ['hide_mobile', 'hide_tablet', 'hide_desktop'];

    private const EXCERPT_LENGTH = 70;

    private function __construct(private readonly array $doc) {}

    /**
     * An empty value starts an empty document. Anything that is not an editor document (such as an
     * HTML string) is refused, so it can never be replaced by an empty one.
     */
    public static function from(mixed $content): self
    {
        if ($content === null || $content === '' || $content === []) {
            return new self(['type' => 'doc', 'content' => []]);
        }

        if (! is_array($content) || ($content['type'] ?? 'doc') !== 'doc' || (isset($content['content']) && ! is_array($content['content']))) {
            throw new InvalidArgumentException('Not an editor document.');
        }

        $nodes = array_values(array_filter((array) ($content['content'] ?? []), 'is_array'));

        return new self(array_replace($content, ['type' => 'doc', 'content' => $nodes]));
    }

    /**
     * True when there is nothing a reader would see: no nodes, or only empty paragraphs and headings
     * (what the editor holds before anything is typed). Any block, image or other node counts as
     * content, and so does anything that is not an editor document.
     */
    public static function isBlank(mixed $content): bool
    {
        if ($content === null || $content === [] || (is_string($content) && trim($content) === '')) {
            return true;
        }

        if (! is_array($content) || ! is_array($content['content'] ?? [])) {
            return false;
        }

        foreach ($content['content'] ?? [] as $node) {
            if (! is_array($node) || ! in_array($node['type'] ?? null, ['paragraph', 'heading'], true) || trim(self::text($node)) !== '') {
                return false;
            }

            foreach ((array) ($node['content'] ?? []) as $child) {
                if (! is_array($child) || ! in_array($child['type'] ?? null, ['text', 'hardBreak'], true)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function toArray(): array
    {
        return $this->doc;
    }

    public function nodes(): array
    {
        return $this->doc['content'];
    }

    public function count(): int
    {
        return count($this->doc['content']);
    }

    public function node(int $index): array
    {
        $this->assertIndex($index);

        return $this->doc['content'][$index];
    }

    public function move(int $from, int $to): self
    {
        $this->assertIndex($from);
        $this->assertIndex($to);

        $nodes = $this->nodes();
        $node = array_splice($nodes, $from, 1);
        array_splice($nodes, $to, 0, $node);

        return $this->with($nodes);
    }

    public function insert(int $position, array $node): self
    {
        if ($position < 0 || $position > $this->count()) {
            throw new InvalidArgumentException('Position out of range.');
        }

        if (! is_string($node['type'] ?? null) || $node['type'] === '') {
            throw new InvalidArgumentException('A node needs a type.');
        }

        $nodes = $this->nodes();
        array_splice($nodes, $position, 0, [$node]);

        return $this->with($nodes);
    }

    /**
     * Adds several nodes at the end as one change. A block whose anchor id is already on the page
     * (or earlier in the added nodes) gets a numbered one (services-2), and links to it inside the
     * added nodes follow, so the page never gets the same HTML id twice.
     */
    public function append(array $nodes): self
    {
        if ($nodes === []) {
            throw new InvalidArgumentException('Nothing to add.');
        }

        $taken = [];

        foreach ($this->nodes() as $node) {
            if (self::isBlock($node) && is_string($node['attrs']['config']['anchor'] ?? null)) {
                $taken[$node['attrs']['config']['anchor']] = true;
            }
        }

        $added = [];
        $renamed = [];

        foreach (array_values($nodes) as $node) {
            if (! is_array($node) || ! is_string($node['type'] ?? null) || $node['type'] === '') {
                throw new InvalidArgumentException('A node needs a type.');
            }

            $anchor = self::isBlock($node) ? ($node['attrs']['config']['anchor'] ?? null) : null;

            if (is_string($anchor) && $anchor !== '') {
                $unique = $anchor;

                for ($i = 2; isset($taken[$unique]); $i++) {
                    $unique = $anchor.'-'.$i;
                }

                if ($unique !== $anchor) {
                    $node['attrs']['config']['anchor'] = $unique;
                    $renamed['#'.$anchor] = '#'.$unique;
                }

                $taken[$unique] = true;
            }

            $added[] = $node;
        }

        if ($renamed !== []) {
            foreach ($added as $i => $node) {
                if (self::isBlock($node) && is_array($node['attrs']['config'] ?? null)) {
                    $added[$i]['attrs']['config'] = self::relink($node['attrs']['config'], $renamed);
                }
            }
        }

        return $this->with([...$this->nodes(), ...$added]);
    }

    private static function relink(array $config, array $renamed): array
    {
        foreach ($config as $key => $value) {
            if (is_array($value)) {
                $config[$key] = self::relink($value, $renamed);
            } elseif (is_string($value) && is_string($key) && ($key === 'url' || str_ends_with($key, '_url')) && isset($renamed[$value])) {
                $config[$key] = $renamed[$value];
            }
        }

        return $config;
    }

    /**
     * Inserts a copy right after the node. A block's anchor id is left out of the copy, so the page
     * never gets the same HTML id twice.
     */
    public function duplicate(int $index): self
    {
        $copy = $this->node($index);

        if (self::isBlock($copy) && is_array($copy['attrs']['config'] ?? null)) {
            unset($copy['attrs']['config']['anchor']);
        }

        return $this->insert($index + 1, $copy);
    }

    public function remove(int $index): self
    {
        $this->assertIndex($index);

        $nodes = $this->nodes();
        array_splice($nodes, $index, 1);

        return $this->with($nodes);
    }

    /** A block is hidden when it is hidden on every device (the same keys as its own form). */
    public function isHidden(int $index): bool
    {
        $node = $this->node($index);

        if (! self::isBlock($node)) {
            return false;
        }

        foreach (self::HIDE_KEYS as $key) {
            if (empty($node['attrs']['config'][$key])) {
                return false;
            }
        }

        return true;
    }

    /** Hides a visible block on every device, or shows a hidden one on every device. */
    public function toggleHidden(int $index): self
    {
        $node = $this->node($index);

        if (! self::isBlock($node)) {
            throw new InvalidArgumentException('Only blocks can be hidden.');
        }

        $hide = ! $this->isHidden($index);
        $config = is_array($node['attrs']['config'] ?? null) ? $node['attrs']['config'] : [];

        foreach (self::HIDE_KEYS as $key) {
            $config[$key] = $hide;
        }

        return $this->withConfig($index, $config);
    }

    public function withConfig(int $index, array $config): self
    {
        $node = $this->node($index);

        if (! self::isBlock($node)) {
            throw new InvalidArgumentException('Only blocks have settings.');
        }

        $node['attrs']['config'] = $config;
        $nodes = $this->nodes();
        $nodes[$index] = $node;

        return $this->with($nodes);
    }

    public function blockId(int $index): ?string
    {
        $node = $this->node($index);

        return self::isBlock($node) ? $node['attrs']['id'] : null;
    }

    public function config(int $index): array
    {
        $node = $this->node($index);

        return is_array($node['attrs']['config'] ?? null) ? $node['attrs']['config'] : [];
    }

    public static function block(string $id, array $config = []): array
    {
        return ['type' => 'customBlock', 'attrs' => ['id' => $id, 'config' => $config]];
    }

    public static function isBlock(array $node): bool
    {
        return ($node['type'] ?? null) === 'customBlock' && is_string($node['attrs']['id'] ?? null) && $node['attrs']['id'] !== '';
    }

    /** The node's text, shortened, for the structure list. */
    public function excerpt(int $index): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', self::text($this->node($index))));

        return mb_strlen($text) > self::EXCERPT_LENGTH ? rtrim(mb_substr($text, 0, self::EXCERPT_LENGTH)).'…' : $text;
    }

    public function hash(): string
    {
        return hash('sha256', (string) json_encode($this->doc));
    }

    private static function text(array $node): string
    {
        $text = is_string($node['text'] ?? null) ? $node['text'] : '';

        foreach ((array) ($node['content'] ?? []) as $child) {
            if (is_array($child)) {
                $text .= ' '.self::text($child);
            }
        }

        return $text;
    }

    private function with(array $nodes): self
    {
        return new self(array_replace($this->doc, ['content' => array_values($nodes)]));
    }

    private function assertIndex(int $index): void
    {
        if ($index < 0 || $index >= $this->count()) {
            throw new InvalidArgumentException('Node index out of range.');
        }
    }
}
