<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamSections\Patterns\Pattern;
use QalamSections\Patterns\Patterns;
use QalamSections\Section;

class SavedSectionBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-section-saved';
    }

    public static function category(): string
    {
        return BlockCategory::LAYOUT;
    }

    public static function getLabel(): string
    {
        return __('qalam-sections::patterns.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(static::getLabel())
            ->schema([
                Select::make('pattern')->label(__('qalam-sections::patterns.singular'))->helperText(__('qalam-sections::patterns.block_help'))
                    ->options(fn () => Pattern::options())->required()->searchable(),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        $id = (int) ($config['pattern'] ?? 0);
        $name = Pattern::query()->whereKey($id)->value('name');
        $label = '<div style="font-size:12px;opacity:.7;margin-bottom:6px">'.e(static::getLabel()).': <strong>'.e($name ?? __('qalam-sections::patterns.missing')).'</strong></div>';

        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">'.$label.($name !== null ? Section::styles().Patterns::render($id) : '').'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return Patterns::placeholder($config['pattern'] ?? 0);
    }
}
