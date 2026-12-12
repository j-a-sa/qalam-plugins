<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use QalamSections\Section;

class TestimonialsBlock extends SectionBlock
{
    public const MAX_ITEMS = 12;

    public const TEXT = ['heading' => 160, 'intro' => 400];

    public const LAYOUTS = ['grid', 'slider'];

    public static function name(): string
    {
        return 'testimonials';
    }

    public static function category(): string
    {
        return BlockCategory::SOCIAL_PROOF;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('intro')->label(static::t('intro'))->rows(2)->maxLength(400),
            Grid::make(2)->schema([
                Radio::make('layout')->label(static::t('layout'))->options(['grid' => static::t('layout_grid'), 'slider' => static::t('layout_slider')])->default('grid')->inline()->in(self::LAYOUTS),
                Radio::make('columns')->label(static::t('columns'))->options([2 => '2', 3 => '3'])->default(3)->inline(),
            ]),
            Repeater::make('items')->label(static::t('testimonials'))->required()->minItems(1)->maxItems(self::MAX_ITEMS)->columns(2)->reorderableWithButtons()->cloneable()->collapsible()
                ->itemLabel(fn (array $state) => $state['name'] ?? null)
                ->schema([
                    Textarea::make('quote')->label(static::t('testimonial_quote'))->required()->rows(3)->maxLength(600)->columnSpanFull(),
                    TextInput::make('name')->label(static::t('person_name'))->required()->maxLength(80),
                    TextInput::make('role')->label(static::t('testimonial_role'))->maxLength(120),
                    static::upload('photo')->label(static::t('photo'))->helperText(static::t('photo_help')),
                    Select::make('stars')->label(static::t('testimonial_stars'))->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])
                        ->placeholder(static::t('testimonial_no_stars'))->rule('nullable')->in(['1', '2', '3', '4', '5']),
                ]),
        ];
    }

    public static function items(array $c): array
    {
        $items = [];

        foreach (array_slice(array_values((array) ($c['items'] ?? [])), 0, self::MAX_ITEMS) as $item) {
            $quote = is_array($item) ? Section::str($item['quote'] ?? null, 600) : '';
            $name = is_array($item) ? Section::str($item['name'] ?? null, 80) : '';

            if ($quote === '' || $name === '') {
                continue;
            }

            $stars = is_numeric($item['stars'] ?? null) ? (int) $item['stars'] : 0;

            $items[] = [
                'quote' => $quote,
                'name' => $name,
                'role' => Section::str($item['role'] ?? null, 120),
                'photo' => Section::image(Section::path($item['photo'] ?? null)),
                'initials' => Section::initials($name),
                'stars' => $stars >= 1 && $stars <= 5 ? $stars : 0,
            ];
        }

        return $items;
    }
}
