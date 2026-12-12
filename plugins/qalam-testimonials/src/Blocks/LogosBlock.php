<?php

namespace QalamTestimonials\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Toggle;

class LogosBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-testimonials-logos';
    }

    public static function category(): string
    {
        return BlockCategory::SOCIAL_PROOF;
    }

    public static function getLabel(): string
    {
        return __('qalam-testimonials::messages.logos_block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-testimonials::messages.logos_block'))
            ->schema([
                Toggle::make('grayscale')->label(__('qalam-testimonials::messages.grayscale'))->default(true),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🏢 '.e(__('qalam-testimonials::messages.logos_block')).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-testimonials-embed" data-qalam-testimonials="logos" data-grayscale="'.(! empty($config['grayscale']) ? '1' : '0').'"></div>';
    }
}
