<?php

namespace QalamGallery\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Storage;

class BeforeAfterBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-gallery-before-after';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    public static function getLabel(): string
    {
        return __('qalam-gallery::messages.before_after');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-gallery::messages.before_after'))
            ->schema([
                FileUpload::make('before')->label(__('qalam-gallery::messages.before'))->image()->required()->disk('uploads')->directory('gallery')->maxSize(8192),
                FileUpload::make('after')->label(__('qalam-gallery::messages.after'))->image()->required()->disk('uploads')->directory('gallery')->maxSize(8192),
                TextInput::make('before_label')->label(__('qalam-gallery::messages.before_label'))->default(__('qalam-gallery::messages.before'))->maxLength(40),
                TextInput::make('after_label')->label(__('qalam-gallery::messages.after_label'))->default(__('qalam-gallery::messages.after'))->maxLength(40),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">↔️ '.e(__('qalam-gallery::messages.before_after')).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $path = fn ($value) => is_array($value) ? (string) reset($value) : (string) $value;
        $before = $path($config['before'] ?? '');
        $after = $path($config['after'] ?? '');

        if ($before === '' || $after === '') {
            return '';
        }

        $disk = Storage::disk('uploads');

        return '<div class="qalam-before-after" style="position:relative;margin:1.5rem 0;border-radius:.8rem;overflow:hidden;user-select:none;direction:ltr">'
            .'<img src="'.e($disk->url($after)).'" alt="'.e($config['after_label'] ?? '').'" loading="lazy" style="display:block;width:100%">'
            .'<div class="qba-before" style="position:absolute;inset:0;width:50%;overflow:hidden;border-right:3px solid #fff"><img src="'.e($disk->url($before)).'" alt="'.e($config['before_label'] ?? '').'" loading="lazy" style="display:block;height:100%;max-width:none;object-fit:cover"></div>'
            .'<span style="position:absolute;top:10px;left:10px;background:rgba(0,0,0,.55);color:#fff;padding:.15rem .6rem;border-radius:999px;font-size:.8rem">'.e($config['before_label'] ?? '').'</span>'
            .'<span style="position:absolute;top:10px;right:10px;background:rgba(0,0,0,.55);color:#fff;padding:.15rem .6rem;border-radius:999px;font-size:.8rem">'.e($config['after_label'] ?? '').'</span>'
            .'<input type="range" min="0" max="100" value="50" aria-label="'.e(__('qalam-gallery::messages.before_after')).'" style="position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:ew-resize;margin:0">'
            .'</div>';
    }
}
