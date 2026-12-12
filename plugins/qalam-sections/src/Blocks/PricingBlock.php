<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section as Panel;

class PricingBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'pricing';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            static::headingFields(),
            Panel::make(static::t('plans'))->compact()->schema([
                Repeater::make('plans')->hiddenLabel()->required()->minItems(1)->maxItems(4)->columns(3)->reorderableWithButtons()->cloneable()->collapsible()
                    ->addActionLabel(static::t('add_plan'))
                    ->itemLabel(fn (array $state) => trim(($state['name'] ?? '').(filled($state['price'] ?? null) ? ' · '.$state['price'] : '')) ?: null)
                    ->schema([
                        TextInput::make('name')->label(static::t('plan_name'))->required()->maxLength(60),
                        TextInput::make('price')->label(static::t('price'))->required()->maxLength(30)->placeholder('199 ر.س'),
                        TextInput::make('period')->label(static::t('period'))->maxLength(30)->placeholder(static::t('period_example')),
                        Textarea::make('features')->label(static::t('plan_features'))->helperText(static::t('lines_help'))->rows(4)->maxLength(1500)->columnSpanFull(),
                        ...static::link('button'),
                        Toggle::make('featured')->label(static::t('featured'))->inline(false),
                    ]),
            ]),
        ];
    }
}
