<?php

namespace QalamAds\Adsense\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamAds\Adsense\Config;

class AdUnitBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-adsense';
    }

    public static function category(): string
    {
        return BlockCategory::COMMERCE;
    }

    public static function getLabel(): string
    {
        return __('qalam-ads::adsense.block');
    }

    public static function options(): array
    {
        return collect((array) Config::get()['units'])->filter(fn ($u) => is_array($u) && ! empty($u['key']))->mapWithKeys(fn ($u) => [$u['key'] => $u['name'] ?: $u['key']])->all();
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-ads::adsense.block'))
            ->schema([Select::make('unit')->label(__('qalam-ads::adsense.unit'))->options(fn () => self::options())->required()->native(false)->helperText(__('qalam-ads::adsense.block_help'))]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">💰 AdSense: <strong>'.e(self::options()[$config['unit'] ?? ''] ?? '—').'</strong></div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $key = preg_match('/^[a-z0-9\-]+$/', (string) ($config['unit'] ?? '')) ? $config['unit'] : '';

        return '<div class="qalam-adsense-embed" data-qalam-adsense="'.$key.'"></div>';
    }
}
