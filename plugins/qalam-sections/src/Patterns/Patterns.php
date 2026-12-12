<?php

namespace QalamSections\Patterns;

use App\Core\Content\ContentRenderer;

/**
 * Saved sections are stored in pages as placeholders and rendered when the page is viewed,
 * so editing a saved section updates every page that uses it.
 */
final class Patterns
{
    public const PLACEHOLDER = '~<div[^>]*data-qalam-pattern="(\d+)"[^>]*></div>~';

    public const MAX_DEPTH = 5;

    public static function placeholder(mixed $id): string
    {
        return '<div class="qalam-pattern-embed" data-qalam-pattern="'.max(0, (int) $id).'"></div>';
    }

    /**
     * Replaces placeholders with the saved section's current content. A saved section that is
     * missing, already being rendered (a cycle) or nested too deeply renders nothing.
     */
    public static function expand(string $html, array $stack = []): string
    {
        if (! str_contains($html, 'data-qalam-pattern=')) {
            return $html;
        }

        return (string) preg_replace_callback(self::PLACEHOLDER, fn (array $m) => self::render((int) $m[1], $stack), $html);
    }

    public static function render(int $id, array $stack = []): string
    {
        if ($id < 1 || in_array($id, $stack, true) || count($stack) >= self::MAX_DEPTH) {
            return '';
        }

        $pattern = Pattern::query()->find($id);

        if (! $pattern || empty($pattern->content)) {
            return '';
        }

        return self::expand(app(ContentRenderer::class)->render($pattern->content), [...$stack, $id]);
    }
}
