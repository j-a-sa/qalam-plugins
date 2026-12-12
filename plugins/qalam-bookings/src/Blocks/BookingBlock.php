<?php

namespace QalamBookings\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamBookings\Models\Event;
use QalamBookings\Models\Service;

class BookingBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-bookings';
    }

    public static function category(): string
    {
        return BlockCategory::FORMS;
    }

    public static function getLabel(): string
    {
        return __('qalam-bookings::messages.block');
    }

    public static function options(): array
    {
        return Service::query()->active()->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['service:'.$id => '🗓️ '.$n])->all()
            + Event::query()->upcoming()->pluck('title', 'id')->mapWithKeys(fn ($n, $id) => ['event:'.$id => '🎟️ '.$n])->all();
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-bookings::messages.block'))
            ->schema([Select::make('item')->label(__('qalam-bookings::messages.block_item'))->options(fn () => self::options())->required()->native(false)]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">'.e(self::options()[$config['item'] ?? ''] ?? __('qalam-bookings::messages.block')).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $item = preg_match('/^(service|event):\d+$/', (string) ($config['item'] ?? '')) ? $config['item'] : '';

        return '<div class="qalam-booking-embed" data-qalam-booking="'.$item.'"></div>';
    }
}
