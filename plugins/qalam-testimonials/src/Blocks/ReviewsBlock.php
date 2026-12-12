<?php

namespace QalamTestimonials\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

class ReviewsBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-testimonials-reviews';
    }

    public static function category(): string
    {
        return BlockCategory::SOCIAL_PROOF;
    }

    public static function getLabel(): string
    {
        return __('qalam-testimonials::messages.reviews_block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-testimonials::messages.reviews_block'))
            ->schema([
                TextInput::make('limit')->label(__('qalam-testimonials::messages.limit'))->numeric()->minValue(1)->maxValue(24)->default(6)->required(),
                Select::make('columns')->label(__('qalam-testimonials::messages.columns'))->options([1 => '1', 2 => '2', 3 => '3', 4 => '4'])->default(3)->required(),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">⭐ '.e(__('qalam-testimonials::messages.reviews_block')).' ('.(int) ($config['limit'] ?? 6).')</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-testimonials-embed" data-qalam-testimonials="reviews" data-limit="'.(int) ($config['limit'] ?? 6).'" data-columns="'.(int) ($config['columns'] ?? 3).'"></div>';
    }
}
