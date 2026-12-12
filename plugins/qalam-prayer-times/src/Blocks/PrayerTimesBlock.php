<?php

namespace QalamPrayerTimes\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamPrayerTimes\Cities;

class PrayerTimesBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-prayer-times';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-prayer-times::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-prayer-times::messages.block'))
            ->schema([
                Select::make('city')->label(__('qalam-prayer-times::messages.city'))->options(Cities::options(app()->getLocale()))->placeholder(__('qalam-prayer-times::messages.default_city')),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        $city = Cities::ALL[$config['city'] ?? '']['ar'] ?? __('qalam-prayer-times::messages.default_city');

        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🕌 '.e(__('qalam-prayer-times::messages.block')).': '.e($city).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $city = isset(Cities::ALL[$config['city'] ?? '']) ? $config['city'] : '';

        return '<div class="qalam-prayer-embed" data-qalam-prayer="'.e($city).'"></div>';
    }
}
