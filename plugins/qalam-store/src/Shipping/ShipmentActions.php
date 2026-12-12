<?php

namespace QalamStore\Shipping;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use QalamStore\Models\Order;

/** The order page's shipment actions: create, print label, update tracking, clear. */
final class ShipmentActions
{
    public static function allowed(): bool
    {
        return auth()->user()?->can('sales.manage') ?? false;
    }

    /** @return list<Action> */
    public static function make(EditRecord $page): array
    {
        $t = fn (string $key, array $replace = []) => __('qalam-store::shipping.'.$key, $replace);
        $refresh = function () use ($page) {
            $page->getRecord()->refresh();
            $page->refreshFormData(['status', 'tracking_carrier', 'tracking_number', 'tracking_url']);

            if (property_exists($page, 'loaded') && is_array($page->loaded)) {
                $page->loaded['status'] = $page->getRecord()->status;
            }
        };

        return [
            Action::make('createShipment')->label($t('create_shipment'))->icon('heroicon-o-truck')->color('primary')
                ->visible(fn (Order $record) => self::allowed() && Carriers::enabled() !== [] && ! Shipments::open($record) && $record->shipment_status !== 'creating' && $record->status !== 'cancelled')
                ->modalHeading($t('create_shipment'))
                ->modalDescription(fn (Order $record) => $record->payment_method === 'cod' && $record->payment_status !== 'paid'
                    ? $t('create_shipment_cod', ['amount' => \QalamStore\Support\Money::format((int) $record->total)]) : $t('create_shipment_help'))
                ->schema(fn (Order $record) => [
                    Select::make('carrier')->label($t('carrier'))->options(array_intersect_key(Carriers::options(), Carriers::enabled()))->required()->native(false)
                        ->default(array_key_first(Carriers::enabled())),
                    TextInput::make('weight')->label($t('weight_kg'))->numeric()->minValue(0.1)->maxValue(1000)->step(0.001)->required()
                        ->default(Parcel::orderWeight($record, Config::resolved())),
                ])
                ->action(function (Order $record, array $data) use ($t, $refresh) {
                    abort_unless(self::allowed(), 403);

                    try {
                        $order = Shipments::create($record, (string) $data['carrier'], (float) $data['weight']);
                    } catch (CarrierException $e) {
                        Notification::make()->danger()->title($t('create_failed'))->body($e->getMessage())->send();

                        return;
                    }

                    $refresh();
                    Notification::make()->success()->title($t('created', ['number' => $order->tracking_number]))->send();
                }),
            Action::make('printLabel')->label($t('print_label'))->icon('heroicon-o-printer')->color('gray')
                ->visible(fn (Order $record) => self::allowed() && Shipments::open($record))
                ->url(fn (Order $record) => route('qalam-store.shipment-label', ['order' => $record->getKey()]), shouldOpenInNewTab: true),
            Action::make('trackShipment')->label($t('update_tracking'))->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn (Order $record) => self::allowed() && in_array($record->shipment_status, ['created', 'in_transit'], true))
                ->action(function (Order $record) use ($t, $refresh) {
                    abort_unless(self::allowed(), 403);
                    $updated = Shipments::track($record);
                    $refresh();
                    $record->refresh();
                    Notification::make()->title($updated > 0 ? $t('tracking_updated', ['status' => self::statusLabel($record)]) : $t('tracking_none'))->{$updated > 0 ? 'success' : 'warning'}()->send();
                }),
            Action::make('clearShipment')->label($t('clear_shipment'))->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (Order $record) => self::allowed() && (filled($record->shipment_carrier) || filled($record->shipment_status)))
                ->requiresConfirmation()->modalDescription($t('clear_confirm'))
                ->action(function (Order $record) use ($t, $refresh) {
                    abort_unless(self::allowed(), 403);
                    Shipments::clear($record);
                    $refresh();
                    Notification::make()->success()->title($t('cleared'))->send();
                }),
        ];
    }

    public static function statusLabel(Order $order): string
    {
        $status = (string) $order->shipment_status;
        $label = trans()->has('qalam-store::shipping.status_'.$status) ? __('qalam-store::shipping.status_'.$status) : $status;

        return trim($label.(filled($order->shipment_status_text) ? ' — '.$order->shipment_status_text : ''));
    }
}
