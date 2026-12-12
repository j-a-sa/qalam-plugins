<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;

class SpacerBlock extends SectionBlock
{
    public static function name(): string
    {
        return 'spacer';
    }

    public static function category(): string
    {
        return BlockCategory::LAYOUT;
    }

    protected static function fields(): array
    {
        return [];
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(static::getLabel())
            ->modalWidth('md')
            ->schema([
                Radio::make('size')->label(static::t('size'))->options(['sm' => static::t('small'), 'md' => static::t('medium'), 'lg' => static::t('large')])->default('md')->inline(),
                Toggle::make('divider')->label(static::t('divider')),
                static::anchorField(),
                ...static::layoutFields(false),
            ]);
    }
}
