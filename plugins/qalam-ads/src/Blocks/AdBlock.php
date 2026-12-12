<?php

namespace QalamAds\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamAds\Models\Ad;

class AdBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-ads';
    }

    public static function category(): string
    {
        return BlockCategory::COMMERCE;
    }

    public static function getLabel(): string
    {
        return __('qalam-ads::messages.block');
    }

    public static function options(): array
    {
        return ['zone:block' => __('qalam-ads::messages.block_rotate')]
            + Ad::query()->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['ad:'.$id => $n])->all();
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-ads::messages.block'))
            ->schema([Select::make('slot')->label(__('qalam-ads::messages.block_slot'))->options(fn () => self::options())->default('zone:block')->required()->native(false)]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">📢 '.e(self::options()[$config['slot'] ?? 'zone:block'] ?? __('qalam-ads::messages.block')).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $slot = preg_match('/^(zone:block|ad:\d+)$/', (string) ($config['slot'] ?? '')) ? $config['slot'] : 'zone:block';

        return '<div class="qalam-ad-embed" data-qalam-ad-slot="'.$slot.'"></div>';
    }
}
