<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamSections\Faq\Faq;

class FaqBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-faq';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-sections::faq.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-sections::faq.block'))
            ->schema([
                Select::make('group')->label(__('qalam-sections::faq.group'))->helperText(__('qalam-sections::faq.block_help'))->options(fn () => Faq::groups())->required(),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        $count = Faq::query()->where('group', $config['group'] ?? '')->count();

        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">❓ '.e(__('qalam-sections::faq.block')).': <strong>'.e($config['group'] ?? '').'</strong> ('.$count.')</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-faq-embed" data-qalam-faq="'.e((string) ($config['group'] ?? 'general')).'"></div>';
    }
}
