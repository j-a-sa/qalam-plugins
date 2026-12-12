<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;

class HeadingBlock extends SectionBlock
{
    public const LEVELS = ['h2', 'h3', 'h4'];

    public const ALIGNMENTS = ['start', 'center', 'end'];

    public const TEXT = ['eyebrow' => 80, 'heading' => 160, 'text' => 600];

    public static function name(): string
    {
        return 'heading';
    }

    public static function category(): string
    {
        return BlockCategory::LAYOUT;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('eyebrow')->label(static::t('eyebrow'))->maxLength(80),
            TextInput::make('heading')->label(static::t('heading'))->required()->maxLength(160),
            Textarea::make('text')->label(static::t('heading_text'))->rows(2)->maxLength(600),
            Grid::make(3)->schema([
                Radio::make('level')->label(static::t('heading_level'))->options(['h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4'])->default('h2')->inline()->in(self::LEVELS),
                Radio::make('align')->label(static::t('align'))->options(['start' => static::t('start'), 'center' => static::t('center'), 'end' => static::t('end')])->default('center')->inline()->in(self::ALIGNMENTS),
                Toggle::make('divider')->label(static::t('divider'))->inline(false),
            ]),
        ];
    }

    public static function level(array $c): string
    {
        return in_array($c['level'] ?? null, self::LEVELS, true) ? $c['level'] : 'h2';
    }

    public static function align(array $c): string
    {
        return in_array($c['align'] ?? null, self::ALIGNMENTS, true) ? $c['align'] : 'center';
    }
}
