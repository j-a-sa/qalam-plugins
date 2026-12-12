<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use QalamSections\Section;

class VideoBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'video';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            TextInput::make('url')->label(static::t('video_url'))->helperText(static::t('video_help'))->required()->maxLength(300)->extraInputAttributes(['dir' => 'ltr'])
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    if (Section::video($value) === null) {
                        $fail(static::t('video_invalid'));
                    }
                }),
            Textarea::make('text')->label(static::t('caption'))->rows(2)->maxLength(400),
        ];
    }
}
