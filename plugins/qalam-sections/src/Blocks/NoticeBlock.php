<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;

class NoticeBlock extends SectionBlock
{
    public const TYPES = ['info' => 'info', 'success' => 'check-circle', 'warning' => 'alert', 'danger' => 'x-circle'];

    public const TEXT = ['title' => 120, 'text' => 1000];

    public static function name(): string
    {
        return 'notice';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            Radio::make('type')->label(static::t('notice_type'))
                ->options(collect(array_keys(self::TYPES))->mapWithKeys(fn (string $type) => [$type => static::t('notice_'.$type)])->all())
                ->default('info')->inline()->in(array_keys(self::TYPES)),
            TextInput::make('title')->label(static::t('title'))->maxLength(120),
            Textarea::make('text')->label(static::t('text'))->helperText(static::t('paragraphs_help'))->required()->rows(3)->maxLength(1000),
            Grid::make(2)->schema([
                Toggle::make('icon')->label(static::t('notice_icon'))->default(true),
                Toggle::make('dismissible')->label(static::t('notice_dismissible'))->helperText(static::t('notice_dismissible_help')),
            ]),
        ];
    }

    public static function type(array $c): string
    {
        return is_string($c['type'] ?? null) && isset(self::TYPES[$c['type']]) ? $c['type'] : 'info';
    }

    public static function hasIcon(array $c): bool
    {
        return ! array_key_exists('icon', $c) || ! empty($c['icon']);
    }
}
