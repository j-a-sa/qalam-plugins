<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

class StepsBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'steps';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('intro')->label(static::t('intro'))->rows(2)->maxLength(400),
            Repeater::make('items')->label(static::t('steps'))->required()->minItems(1)->maxItems(8)->reorderableWithButtons()->cloneable()->collapsible()
                ->itemLabel(fn (array $state) => $state['title'] ?? null)
                ->schema([
                    TextInput::make('title')->label(static::t('title'))->required()->maxLength(100),
                    Textarea::make('text')->label(static::t('text'))->rows(2)->maxLength(400),
                ]),
        ];
    }
}
