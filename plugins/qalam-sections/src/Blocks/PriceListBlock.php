<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section as Panel;
use QalamSections\Section;

class PriceListBlock extends SectionBlock
{
    public const MAX_GROUPS = 8;

    public const MAX_ITEMS = 30;

    public const TEXT = ['heading' => 160, 'intro' => 400];

    public static function name(): string
    {
        return 'price-list';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            static::headingFields(),
            Radio::make('columns')->label(static::t('columns'))->options([1 => '1', 2 => '2'])->default(2)->inline(),
            Panel::make(static::t('price_groups'))->compact()->schema([
                Repeater::make('groups')->hiddenLabel()->required()->minItems(1)->maxItems(self::MAX_GROUPS)->reorderableWithButtons()->cloneable()->collapsible()
                    ->addActionLabel(static::t('add_price_group'))
                    ->itemLabel(fn (array $state) => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->label(static::t('price_group_title'))->maxLength(120),
                        Repeater::make('items')->label(static::t('items'))->required()->minItems(1)->maxItems(self::MAX_ITEMS)->reorderableWithButtons()->cloneable()
                            ->addActionLabel(static::t('add_price_item'))
                            ->table([
                                TableColumn::make(static::t('price_item_name'))->markAsRequired()->width('30%'),
                                TableColumn::make(static::t('price'))->width('18%'),
                                TableColumn::make(static::t('price_item_description')),
                            ])
                            ->schema([
                                TextInput::make('name')->hiddenLabel()->required()->maxLength(120),
                                TextInput::make('price')->hiddenLabel()->maxLength(40),
                                Textarea::make('description')->hiddenLabel()->rows(1)->autosize()->maxLength(300),
                            ]),
                    ]),
            ]),
        ];
    }

    public static function groups(array $c): array
    {
        $groups = [];

        foreach (array_slice(array_values((array) ($c['groups'] ?? [])), 0, self::MAX_GROUPS) as $group) {
            $items = [];

            foreach (array_slice(array_values((array) (is_array($group) ? ($group['items'] ?? []) : [])), 0, self::MAX_ITEMS) as $item) {
                $name = is_array($item) ? Section::str($item['name'] ?? null, 120) : '';

                if ($name !== '') {
                    $items[] = ['name' => $name, 'description' => Section::str($item['description'] ?? null, 300), 'price' => Section::str($item['price'] ?? null, 40)];
                }
            }

            if ($items !== []) {
                $groups[] = ['title' => Section::str($group['title'] ?? null, 120), 'items' => $items];
            }
        }

        return $groups;
    }
}
