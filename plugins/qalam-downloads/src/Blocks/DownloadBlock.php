<?php

namespace QalamDownloads\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamDownloads\Models\File;

class DownloadBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-downloads';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-downloads::messages.block');
    }

    public static function options(): array
    {
        return collect(File::categories())->mapWithKeys(fn ($c) => ['cat:'.$c => '📁 '.$c])->all()
            + File::query()->orderBy('title')->pluck('title', 'id')->mapWithKeys(fn ($t, $id) => ['file:'.$id => '📄 '.$t])->all();
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->modalHeading(__('qalam-downloads::messages.block'))
            ->schema([Select::make('item')->label(__('qalam-downloads::messages.block_item'))->options(fn () => self::options())->required()->searchable()]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">⬇️ '.e(self::options()[$config['item'] ?? ''] ?? __('qalam-downloads::messages.block')).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-downloads-embed" data-qalam-downloads="'.e((string) ($config['item'] ?? '')).'"></div>';
    }
}
