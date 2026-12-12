<?php

namespace QalamStore\Shipping;

use Illuminate\Support\Facades\Cache;
use QalamStore\Models\ShippingZone;
use Throwable;

/**
 * A zone priced by a carrier's live rate. Quotes are cached briefly (failures too, for less), and any
 * failure or slow answer falls back to the zone's fixed fee: the carrier never blocks the cart or checkout.
 * The carrier is asked for the zone's own spelling of the city and whole kilograms, at most BUDGET times a
 * minute for the whole site; checkout ($live false) uses only a cached quote, never a live call.
 */
final class LiveRates
{
    public const TTL = 600;

    public const FAILED_TTL = 120;

    public const BUDGET = 30;

    /**
     * @param  list<array>  $lines  Pricing lines (each with its product and quantity)
     */
    public static function fee(ShippingZone $zone, array $lines, string $city, int $fixed, bool $live = true): int
    {
        $city = (string) $zone->cityName($city);

        if (blank($zone->rate_carrier) || $lines === [] || $city === '') {
            return $fixed;
        }

        try {
            $config = Config::resolved();
            $carrier = Carriers::find((string) $zone->rate_carrier, $config);

            if (! $carrier || ! $carrier->enabled() || ! $carrier->supportsRates()) {
                return $fixed;
            }

            $kilos = Parcel::total(array_map(fn (array $line) => [$line['product']->weight ?? null, (int) $line['quantity']], $lines), $config);
            $kilos = max(1, ceil($kilos));
            $pieces = min(20, (int) array_sum(array_column($lines, 'quantity')));
            $key = 'qalam-store:rate:'.sha1($carrier->id().'|'.($carrier->testMode() ? 't' : 'l').'|'.ShippingZone::key($city).'|'.$kilos.'|'.$pieces.'|'.($config['shipper_city'] ?? ''));
            $cached = Cache::get($key);

            if (is_array($cached)) {
                return $cached['fee'] ?? $fixed;
            }

            if (! $live || ! self::underBudget()) {
                return $fixed;
            }

            try {
                $fee = $carrier->rate($city, (float) $kilos, $pieces);
            } catch (Throwable) {
                $fee = null;
            }

            Cache::put($key, ['fee' => $fee], $fee === null ? self::FAILED_TTL : self::TTL);

            return $fee ?? $fixed;
        } catch (Throwable $e) {
            report($e);

            return $fixed;
        }
    }

    private static function underBudget(): bool
    {
        $key = 'qalam-store:rate-budget:'.now()->format('YmdHi');
        Cache::add($key, 0, 120);

        return (int) Cache::increment($key) <= self::BUDGET;
    }
}
