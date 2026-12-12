<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use QalamSections\Section;

class BeforeAfterBlock extends SectionBlock
{
    public const TEXT = ['heading' => 160, 'intro' => 400, 'before_label' => 40, 'after_label' => 40];

    public static function name(): string
    {
        return 'before-after';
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
            Grid::make(2)->schema([
                static::upload('before')->label(static::t('ba_before_image'))->required(),
                static::upload('after')->label(static::t('ba_after_image'))->required(),
            ]),
            Grid::make(3)->schema([
                TextInput::make('before_label')->label(static::t('ba_before_label'))->placeholder(static::t('ba_before'))->maxLength(40),
                TextInput::make('after_label')->label(static::t('ba_after_label'))->placeholder(static::t('ba_after'))->maxLength(40),
                TextInput::make('start')->label(static::t('ba_start'))->helperText(static::t('ba_start_help'))->numeric()->integer()->minValue(0)->maxValue(100)->default(50)->suffix('%'),
            ]),
        ];
    }

    public static function images(array $c): ?array
    {
        $before = Section::image(Section::path($c['before'] ?? null));
        $after = Section::image(Section::path($c['after'] ?? null));

        return $before && $after ? ['before' => $before, 'after' => $after] : null;
    }

    public static function start(array $c): int
    {
        return is_numeric($c['start'] ?? null) ? max(0, min(100, (int) $c['start'])) : 50;
    }

    public static function label(array $c, string $side): string
    {
        return Section::str($c[$side.'_label'] ?? null, 40);
    }
}
