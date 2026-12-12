<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

class FeaturesBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'features';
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
            Radio::make('columns')->label(static::t('columns'))->options([2 => '2', 3 => '3', 4 => '4'])->default(3)->inline(),
            Repeater::make('items')->label(static::t('items'))->required()->minItems(1)->maxItems(12)->columns(3)->reorderableWithButtons()->cloneable()->collapsible()
                ->itemLabel(fn (array $state) => $state['title'] ?? null)
                ->schema([
                    TextInput::make('icon')->label(static::t('icon'))->helperText(static::t('icon_help'))->maxLength(8),
                    TextInput::make('title')->label(static::t('title'))->required()->maxLength(100)->columnSpan(2),
                    Textarea::make('text')->label(static::t('text'))->rows(2)->maxLength(400)->columnSpanFull(),
                    TextInput::make('url')->label(static::t('card_link'))->helperText(static::t('card_link_help'))->maxLength(500)
                        ->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull()
                        ->rule('nullable')->rule('regex:#^(https?://|/(?!/)|\#)#i'),
                ]),
        ];
    }
}
