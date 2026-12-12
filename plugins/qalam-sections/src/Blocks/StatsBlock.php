<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;

class StatsBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'stats';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Repeater::make('items')->label(static::t('items'))->required()->minItems(1)->maxItems(6)->columns(2)->reorderableWithButtons()->cloneable()
                ->schema([
                    TextInput::make('value')->label(static::t('value'))->required()->maxLength(20)->placeholder('+250'),
                    TextInput::make('label')->label(static::t('label'))->required()->maxLength(60),
                ]),
        ];
    }
}
