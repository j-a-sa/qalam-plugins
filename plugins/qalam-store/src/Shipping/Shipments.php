<?php

namespace QalamStore\Shipping;

use Illuminate\Support\Facades\DB;
use QalamStore\Models\Order;

/**
 * Shipments made from the order page. The AWB goes into the order's existing tracking fields (carrier,
 * number, public tracking link), so the customer page and notifications show it as before.
 */
final class Shipments
{
    public const OPEN_DAYS = 60;

    /** True while the order has a shipment that is neither cancelled nor cleared. */
    public static function open(Order $order): bool
    {
        return filled($order->shipment_carrier) && $order->shipment_status !== 'cancelled';
    }

    /**
     * Creates the shipment and marks a pending or processing order shipped (one status change, so the
     * "shipped" message goes out once, with the tracking number already on the order). Only a clear refusal
     * frees the order for another try: when the carrier could not be reached or gave no clear answer the
     * shipment may exist, so the order stays "creating" until staff check with the carrier and clear it.
     */
    public static function create(Order $order, string $carrierId, ?float $weight = null): Order
    {
        $carrier = Carriers::find($carrierId);

        if (! $carrier || ! $carrier->enabled()) {
            throw new CarrierException(__('qalam-store::shipping.error_disabled'));
        }

        if ($order->status === 'cancelled') {
            throw new CarrierException(__('qalam-store::shipping.error_cancelled_order'));
        }

        $claim = DB::transaction(function () use ($order) {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (self::open($locked) || $locked->shipment_status === 'creating') {
                return false;
            }

            $locked->forceFill(['shipment_status' => 'creating', 'shipment_carrier' => null])->saveQuietly();

            return true;
        });

        if (! $claim) {
            throw new CarrierException(__('qalam-store::shipping.error_duplicate'));
        }

        try {
            $result = $carrier->create(Parcel::fromOrder($order->fresh(), Config::resolved(), $weight));
        } catch (\Throwable $e) {
            if ($e instanceof CarrierException && ! $e->uncertain) {
                Order::query()->whereKey($order->getKey())->where('shipment_status', 'creating')->update(['shipment_status' => null]);

                throw $e;
            }

            if (! $e instanceof CarrierException) {
                report($e);
            }

            throw CarrierException::from($carrier->name(), __('qalam-store::shipping.error_uncertain'), true);
        }

        return DB::transaction(function () use ($order, $carrier, $result) {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $data = [
                'shipment_carrier' => $carrier->id(),
                'shipment_label' => $result['label'],
                'shipment_status' => 'created',
                'shipment_status_text' => null,
                'shipment_created_at' => now(),
                'shipment_tracked_at' => null,
                'tracking_carrier' => $carrier->name(),
                'tracking_number' => $result['awb'],
                'tracking_url' => $carrier->trackingUrl($result['awb']),
            ];

            if (in_array($locked->status, ['pending', 'processing'], true)) {
                $data['status'] = 'shipped';
            }

            $locked->update($data);

            return $locked;
        });
    }

    /** Forgets the shipment on this order (staff cancel it with the carrier themselves), so a new one can be made. */
    public static function clear(Order $order): void
    {
        $order->update([
            'shipment_carrier' => null, 'shipment_label' => null, 'shipment_status' => null, 'shipment_status_text' => null,
            'shipment_created_at' => null, 'shipment_tracked_at' => null, 'tracking_carrier' => null, 'tracking_number' => null, 'tracking_url' => null,
        ]);
    }

    public static function label(Order $order): string
    {
        $carrier = Carriers::find($order->shipment_carrier);
        $awb = Carrier::validAwb($order->tracking_number);

        if (! $carrier || ! $carrier->configured() || $awb === null || ! self::open($order)) {
            throw new CarrierException(__('qalam-store::shipping.error_no_shipment'));
        }

        return $carrier->label($awb, $order->shipment_label);
    }

    /**
     * Updates open shipments from the carriers (the "qalam-store:track-shipments" schedule). A delivered
     * order becomes "completed" with one status change, so its message is sent once and never again.
     *
     * @return int The shipments updated
     */
    public static function track(?Order $only = null): int
    {
        $orders = $only ? collect([$only]) : Order::query()
            ->whereIn('shipment_carrier', Carriers::IDS)
            ->whereIn('shipment_status', ['created', 'in_transit'])
            ->where('shipment_created_at', '>=', now()->subDays(self::OPEN_DAYS))
            ->orderByRaw('shipment_tracked_at IS NOT NULL')->orderBy('shipment_tracked_at')
            ->limit(200)->get();
        $updated = 0;

        foreach ($orders->groupBy('shipment_carrier') as $carrierId => $group) {
            $carrier = Carriers::find((string) $carrierId);

            if (! $carrier || ! $carrier->configured()) {
                continue;
            }

            $awbs = $group->mapWithKeys(fn (Order $o) => [(string) Carrier::validAwb($o->tracking_number) => $o->getKey()])->forget('')->all();
            $results = $awbs === [] ? [] : $carrier->track(array_map('strval', array_keys($awbs)));

            foreach ($results as $awb => $result) {
                if (! isset($awbs[$awb]) || ! in_array($result['status'] ?? null, ['created', 'in_transit', 'delivered'], true)) {
                    continue;
                }

                $updated += self::apply((int) $awbs[$awb], (string) $awb, $result['status'], Carrier::cleanText($result['text'] ?? ''));
            }
        }

        return $updated;
    }

    private static function apply(int $orderId, string $awb, string $status, string $text): int
    {
        return DB::transaction(function () use ($orderId, $awb, $status, $text) {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();

            if (! $order || $order->tracking_number !== $awb || ! in_array($order->shipment_status, ['created', 'in_transit'], true)) {
                return 0;
            }

            $data = ['shipment_status' => $status, 'shipment_status_text' => $text !== '' ? $text : null, 'shipment_tracked_at' => now()];

            if ($status === 'delivered' && in_array($order->status, ['pending', 'processing', 'shipped'], true)) {
                $data['status'] = 'completed';
            }

            $order->update($data);

            return 1;
        });
    }
}
