<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;

class HeroBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'hero';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('eyebrow')->label(static::t('eyebrow'))->maxLength(80),
            TextInput::make('heading')->label(static::t('heading'))->required()->maxLength(160),
            Textarea::make('text')->label(static::t('text'))->rows(3)->maxLength(600),
            Grid::make(2)->schema([...static::link('primary', 'primary_button'), ...static::link('secondary', 'secondary_button')]),
            Grid::make(2)->schema([
                static::upload('image'),
                Radio::make('layout')->label(static::t('layout'))->options(['center' => static::t('layout_center'), 'split' => static::t('layout_split'), 'cover' => static::t('layout_cover')])->default('center'),
            ]),
        ];
    }
}
