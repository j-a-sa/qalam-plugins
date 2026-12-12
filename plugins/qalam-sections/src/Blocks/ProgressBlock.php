<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use QalamSections\Section;

class ProgressBlock extends SectionBlock
{
    public const MAX_ITEMS = 10;

    public const TEXT = ['heading' => 160, 'intro' => 400];

    public static function name(): string
    {
        return 'progress';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('intro')->label(static::t('intro'))->rows(2)->maxLength(400),
            Repeater::make('items')->label(static::t('progress_bars'))->required()->minItems(1)->maxItems(self::MAX_ITEMS)->columns(3)->reorderableWithButtons()->cloneable()
                ->itemLabel(fn (array $state) => $state['label'] ?? null)
                ->schema([
                    TextInput::make('label')->label(static::t('label'))->required()->maxLength(80)->columnSpan(2),
                    TextInput::make('percent')->label(static::t('progress_percent'))->required()->numeric()->integer()->minValue(0)->maxValue(100)->suffix('%'),
                ]),
        ];
    }

    public static function items(array $c): array
    {
        $items = [];

        foreach (array_slice(array_values((array) ($c['items'] ?? [])), 0, self::MAX_ITEMS) as $item) {
            $label = is_array($item) ? Section::str($item['label'] ?? null, 80) : '';

            if ($label === '') {
                continue;
            }

            $percent = is_numeric($item['percent'] ?? null) ? max(0, min(100, (int) round((float) $item['percent']))) : 0;
            $arabic = CountdownBlock::arabicDigits();

            $items[] = ['label' => $label, 'percent' => $percent, 'text' => Section::digits($percent).($arabic ? '٪' : '%')];
        }

        return $items;
    }
}
