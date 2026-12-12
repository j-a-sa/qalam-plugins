<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;

class SplitBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'split';
    }

    public static function category(): string
    {
        return BlockCategory::LAYOUT;
    }

    protected static function fields(): array
    {
        return [
            Grid::make(2)->schema([
                static::upload('image')->required(),
                Radio::make('image_side')->label(static::t('image_side'))->options(['start' => static::t('start'), 'end' => static::t('end')])->default('start'),
            ]),
            TextInput::make('eyebrow')->label(static::t('eyebrow'))->maxLength(80),
            TextInput::make('heading')->label(static::t('heading'))->required()->maxLength(160),
            Textarea::make('text')->label(static::t('text'))->rows(4)->maxLength(1500),
            Textarea::make('bullets')->label(static::t('bullets'))->helperText(static::t('lines_help'))->rows(3)->maxLength(1000),
            Grid::make(2)->schema(static::link('button')),
        ];
    }
}
