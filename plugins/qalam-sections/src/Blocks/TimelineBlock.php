<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section as Panel;
use QalamSections\Section;

class TimelineBlock extends SectionBlock
{
    public const MAX_ITEMS = 20;

    public const TEXT = ['heading' => 160, 'intro' => 400];

    public static function name(): string
    {
        return 'timeline';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    protected static function fields(): array
    {
        return [
            static::headingFields(),
            Panel::make(static::t('timeline_entries'))->compact()->schema([
                Repeater::make('items')->hiddenLabel()->required()->minItems(2)->maxItems(self::MAX_ITEMS)->reorderableWithButtons()->cloneable()
                    ->addActionLabel(static::t('add_timeline_entry'))
                    ->table([
                        TableColumn::make(static::t('timeline_date'))->width('22%'),
                        TableColumn::make(static::t('title'))->markAsRequired()->width('30%'),
                        TableColumn::make(static::t('text')),
                    ])
                    ->schema([
                        TextInput::make('date')->hiddenLabel()->maxLength(60),
                        TextInput::make('title')->hiddenLabel()->required()->maxLength(120),
                        Textarea::make('text')->hiddenLabel()->rows(1)->autosize()->maxLength(600),
                    ]),
            ]),
        ];
    }

    public static function items(array $c): array
    {
        $items = [];

        foreach (array_slice(array_values((array) ($c['items'] ?? [])), 0, self::MAX_ITEMS) as $item) {
            $title = is_array($item) ? Section::str($item['title'] ?? null, 120) : '';

            if ($title !== '') {
                $items[] = ['date' => Section::str($item['date'] ?? null, 60), 'title' => $title, 'text' => Section::str($item['text'] ?? null, 600)];
            }
        }

        return $items;
    }
}
