<?php

namespace QalamPodcast\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use QalamPodcast\Models\Episode;

class PodcastBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-podcast';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-podcast::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->modalHeading(__('qalam-podcast::messages.block'))
            ->schema([Select::make('episode')->label(__('qalam-podcast::messages.episode'))->placeholder(__('qalam-podcast::messages.latest_episode'))->searchable()
                ->options(fn () => Episode::ordered(Episode::query())->limit(200)->pluck('title', 'slug')->all())]);
    }

    public static function toPreviewHtml(array $config): string
    {
        $title = filled($config['episode'] ?? null) ? Episode::query()->where('slug', $config['episode'])->value('title') : __('qalam-podcast::messages.latest_episode');

        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🎧 '.e(__('qalam-podcast::messages.block')).' · '.e((string) $title).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-podcast-embed" data-qalam-podcast="'.e((string) ($config['episode'] ?? 'latest') ?: 'latest').'"></div>';
    }
}
