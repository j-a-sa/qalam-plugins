<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section as Panel;
use QalamSections\Section;

class AccordionBlock extends SectionBlock
{
    public const MAX_ITEMS = 20;

    public const TEXT = ['heading' => 160, 'intro' => 400];

    public static function name(): string
    {
        return 'accordion';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    protected static function fields(): array
    {
        return [
            static::headingFields(),
            Panel::make(static::t('items'))->compact()->schema([
                Grid::make(2)->schema([
                    Toggle::make('first_open')->label(static::t('accordion_first_open'))->default(true),
                    Toggle::make('single')->label(static::t('accordion_single')),
                ]),
                Repeater::make('items')->hiddenLabel()->required()->minItems(2)->maxItems(self::MAX_ITEMS)->reorderableWithButtons()->cloneable()->collapsible()
                    ->addActionLabel(static::t('add_accordion_item'))
                    ->itemLabel(fn (array $state) => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->label(static::t('title'))->required()->maxLength(160),
                        Textarea::make('body')->label(static::t('text'))->helperText(static::t('paragraphs_help'))->rows(4)->maxLength(4000),
                    ]),
            ]),
        ];
    }

    public static function items(array $c): array
    {
        $items = [];

        foreach (array_values((array) ($c['items'] ?? [])) as $item) {
            $title = is_array($item) ? Section::str($item['title'] ?? null, 160) : '';

            if ($title !== '') {
                $items[] = ['title' => $title, 'body' => Section::paragraphs(Section::str($item['body'] ?? null, 4000))];
            }
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }

    public static function firstOpen(array $c): bool
    {
        return ! array_key_exists('first_open', $c) || ! empty($c['first_open']);
    }
}
