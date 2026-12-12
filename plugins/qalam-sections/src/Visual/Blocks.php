<?php

namespace QalamSections\Visual;

use App\Plugins\PluginManager;
use QalamSections\Blocks\SavedSectionBlock;
use QalamSections\Blocks\SectionBlock;
use QalamSections\Patterns\Pattern;

/**
 * The editor blocks of the active plugins, as the visual editor lists and edits them.
 */
final class Blocks
{
    /** @return array<string, class-string> block id => block class */
    public static function all(): array
    {
        $blocks = [];

        foreach (app(PluginManager::class)->editorBlocks() as $block) {
            if (is_string($block) && class_exists($block) && method_exists($block, 'getId')) {
                $blocks[$block::getId()] = $block;
            }
        }

        return $blocks;
    }

    public static function find(?string $id): ?string
    {
        return $id === null ? null : (self::all()[$id] ?? null);
    }

    /** Blocks that can be added from the visual editor (saved sections are listed on their own). */
    public static function addable(): array
    {
        $options = [];

        foreach (self::all() as $id => $block) {
            if ($block !== SavedSectionBlock::class) {
                $options[$id] = $block::getLabel();
            }
        }

        return $options;
    }

    /**
     * The same blocks in the picker's groups, in the picker's order.
     *
     * @return array<string, array<string, string>> group label => [block id => block label]
     */
    public static function grouped(): array
    {
        $addable = self::addable();
        $groups = [];

        foreach (app(PluginManager::class)->groupedEditorBlocks() as $group => $blocks) {
            foreach ($blocks as $block) {
                $id = is_string($block) && method_exists($block, 'getId') ? $block::getId() : null;

                if ($id !== null && isset($addable[$id])) {
                    $groups[$group][$id] = $addable[$id];
                }
            }
        }

        return $groups;
    }

    /**
     * The visual editor's picker: each group with its blocks and the text its search looks in. Saved
     * sections come last as a group of their own, with the value addNode() expects for them.
     *
     * @return array<int, array{label: string, search: array<int, string>, blocks: array<int, array{id: string, label: string, search: string}>}>
     */
    public static function picker(): array
    {
        $groups = self::grouped();

        if (self::find(SavedSectionBlock::getId()) !== null && ($saved = self::savedSections()) !== []) {
            $groups[__('qalam-sections::patterns.title')] = collect($saved)->mapWithKeys(fn ($name, $id) => ['saved:'.$id => (string) $name])->all();
        }

        $picker = [];

        foreach ($groups as $label => $blocks) {
            $entries = [];

            foreach ($blocks as $id => $name) {
                $entries[] = ['id' => (string) $id, 'label' => $name, 'search' => $label.' '.$name];
            }

            $picker[] = ['label' => (string) $label, 'search' => array_column($entries, 'search'), 'blocks' => $entries];
        }

        return $picker;
    }

    public static function savedSections(): array
    {
        return Pattern::options();
    }

    /** Page sections carry the hide-on-device settings, so only they can be hidden from the list. */
    public static function hideable(?string $id): bool
    {
        $block = self::find($id);

        return $block !== null && is_subclass_of($block, SectionBlock::class);
    }

    public static function label(Document $document, int $index): string
    {
        $id = $document->blockId($index);

        if ($id === null) {
            return $document->excerpt($index);
        }

        $block = self::find($id);

        if ($block === null) {
            return __('qalam-sections::visual.unknown_block', ['id' => $id]);
        }

        $config = $document->config($index);

        if ($block === SavedSectionBlock::class) {
            $name = Pattern::query()->whereKey((int) ($config['pattern'] ?? 0))->value('name');

            return $block::getLabel().': '.($name ?? __('qalam-sections::patterns.missing'));
        }

        $title = $config['heading'] ?? $config['title'] ?? null;
        $title = is_string($title) ? trim($title) : '';

        return $block::getLabel().($title !== '' ? ' — '.mb_strimwidth($title, 0, 50, '…') : '');
    }

    /** The node type, in words, for content that is not a block. */
    public static function typeLabel(array $node): string
    {
        $type = (string) ($node['type'] ?? '');
        $key = 'qalam-sections::visual.types.'.$type;

        return trans()->has($key) ? __($key) : __('qalam-sections::visual.types.other');
    }
}
