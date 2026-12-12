<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use QalamSections\Section;

class TabsBlock extends SectionBlock
{
    public const MAX_TABS = 8;

    public static function name(): string
    {
        return 'tabs';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Radio::make('orientation')->label(static::t('tabs_orientation'))->options(['horizontal' => static::t('tabs_horizontal'), 'vertical' => static::t('tabs_vertical')])->default('horizontal')->inline(),
            Repeater::make('tabs')->label(static::t('tabs'))->required()->minItems(2)->maxItems(self::MAX_TABS)->reorderableWithButtons()->cloneable()->collapsible()
                ->itemLabel(fn (array $state) => $state['title'] ?? null)
                ->schema([
                    TextInput::make('title')->label(static::t('title'))->required()->maxLength(80),
                    Textarea::make('body')->label(static::t('text'))->helperText(static::t('paragraphs_help'))->rows(5)->maxLength(4000),
                ]),
        ];
    }

    /**
     * Tabs with a title, at most eight, each with its body as escaped paragraphs.
     */
    public static function items(array $c): array
    {
        $items = [];

        foreach (array_values((array) ($c['tabs'] ?? [])) as $tab) {
            $title = is_array($tab) ? trim((string) ($tab['title'] ?? '')) : '';

            if ($title !== '') {
                $items[] = ['title' => $title, 'body' => Section::paragraphs($tab['body'] ?? '')];
            }
        }

        return array_slice($items, 0, self::MAX_TABS);
    }

    /**
     * Stable ids for one tab set, so the saved HTML does not change between renders.
     */
    public static function domId(array $c): string
    {
        static $seen = [];

        $base = 'qs-tabs-'.substr(md5((string) json_encode([$c['tabs'] ?? [], $c['heading'] ?? null, $c['anchor'] ?? null])), 0, 8);
        $seen[$base] = ($seen[$base] ?? 0) + 1;

        return $seen[$base] > 1 ? $base.'-'.$seen[$base] : $base;
    }
}
