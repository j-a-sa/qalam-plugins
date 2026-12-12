<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

class LogosBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'logos';
    }

    public static function category(): string
    {
        return BlockCategory::SOCIAL_PROOF;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            static::upload('logos', true)->required(),
            Toggle::make('grayscale')->label(static::t('grayscale'))->default(true),
        ];
    }
}
