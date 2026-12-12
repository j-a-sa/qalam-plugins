<?php

namespace QalamGallery\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamGallery\Models\Gallery;

class GalleryBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-gallery';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    public static function getLabel(): string
    {
        return __('qalam-gallery::messages.gallery_block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-gallery::messages.gallery_block'))
            ->schema([
                Select::make('gallery')->label(__('qalam-gallery::messages.gallery'))->options(fn () => Gallery::query()->orderBy('name')->pluck('name', 'id')->all())->required(),
                Select::make('layout')->label(__('qalam-gallery::messages.layout'))->options(['grid' => __('qalam-gallery::messages.grid'), 'slider' => __('qalam-gallery::messages.slider')])->default('grid')->required(),
                Select::make('columns')->label(__('qalam-gallery::messages.columns'))->options([2 => '2', 3 => '3', 4 => '4', 5 => '5', 6 => '6'])->default(3),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        $gallery = Gallery::query()->find((int) ($config['gallery'] ?? 0));

        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🖼️ '.e($gallery?->name ?? __('qalam-gallery::messages.gallery_block')).' ('.count((array) $gallery?->images).')</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $layout = ($config['layout'] ?? 'grid') === 'slider' ? 'slider' : 'grid';

        return '<div class="qalam-gallery-embed" data-qalam-gallery="'.$layout.'" data-id="'.(int) ($config['gallery'] ?? 0).'" data-columns="'.max(2, min(6, (int) ($config['columns'] ?? 3))).'"></div>';
    }
}
