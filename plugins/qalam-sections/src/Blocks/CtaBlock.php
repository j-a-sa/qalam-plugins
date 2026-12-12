<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;

class CtaBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'cta';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->required()->maxLength(160),
            Textarea::make('text')->label(static::t('text'))->rows(2)->maxLength(500),
            Grid::make(2)->schema([...static::link('primary', 'primary_button'), ...static::link('secondary', 'secondary_button')]),
        ];
    }
}
