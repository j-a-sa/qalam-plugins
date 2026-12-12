<?php

namespace QalamGallery\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\TextInput;

class VideoBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-gallery-video';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    public static function getLabel(): string
    {
        return __('qalam-gallery::messages.video');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-gallery::messages.video'))
            ->schema([
                TextInput::make('url')->label(__('qalam-gallery::messages.video_url'))->helperText(__('qalam-gallery::messages.video_help'))->url()->required()->maxLength(500)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('title')->label(__('qalam-gallery::messages.video_title'))->maxLength(160),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">▶️ '.e($config['title'] ?? $config['url'] ?? '').'</div>';
    }

    public static function parse(string $url): ?array
    {
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            return ['type' => 'youtube', 'id' => $m[1]];
        }

        if (preg_match('~vimeo\.com/(?:video/)?(\d{6,12})~', $url, $m)) {
            return ['type' => 'vimeo', 'id' => $m[1]];
        }

        if (preg_match('~^https?://[^\s"]+\.(mp4|webm)(\?[^\s"]*)?$~i', $url)) {
            return ['type' => 'file', 'id' => $url];
        }

        return null;
    }

    public static function toHtml(array $config, array $data): string
    {
        $video = self::parse((string) ($config['url'] ?? ''));
        $title = (string) ($config['title'] ?? '');

        if (! $video) {
            return '';
        }

        $frame = 'position:relative;aspect-ratio:16/9;margin:1.5rem 0;border-radius:.8rem;overflow:hidden;background:#000';

        if ($video['type'] === 'file') {
            return '<div style="'.$frame.'"><video src="'.e($video['id']).'" controls preload="metadata" style="width:100%;height:100%" title="'.e($title).'"></video></div>';
        }

        if ($video['type'] === 'vimeo') {
            return '<div style="'.$frame.'"><iframe src="https://player.vimeo.com/video/'.$video['id'].'?dnt=1" title="'.e($title).'" loading="lazy" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen style="position:absolute;inset:0;width:100%;height:100%;border:0"></iframe></div>';
        }

        $id = $video['id'];

        return '<div class="qalam-yt" data-yt="'.$id.'" data-title="'.e($title).'" style="'.$frame.';cursor:pointer" role="button" tabindex="0" aria-label="'.e(__('qalam-gallery::messages.play').' '.$title).'">'
            .'<img src="https://i.ytimg.com/vi/'.$id.'/hqdefault.jpg" alt="'.e($title).'" loading="lazy" style="width:100%;height:100%;object-fit:cover;opacity:.9">'
            .'<span style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:68px;height:48px;border-radius:12px;background:#f00;display:grid;place-items:center"><span style="width:0;height:0;border-style:solid;border-width:10px 0 10px 18px;border-color:transparent transparent transparent #fff;margin-left:4px"></span></span>'
            .'</div>';
    }
}
