<?php

namespace QalamStore\Shipping;

use QalamStore\Models\Order;
use QalamStore\Models\Product;

/** What a carrier needs to ship one order: both addresses, piece count, weight and the amount to collect. */
final class Parcel
{
    public function __construct(
        public readonly string $reference,
        public readonly array $consignee,
        public readonly array $shipper,
        public readonly int $pieces,
        public readonly float $weight,
        public readonly int $cod,
        public readonly int $value,
        public readonly string $description,
    ) {}

    public static function fromOrder(Order $order, array $config, ?float $weight = null): self
    {
        $order->loadMissing('items');
        $address = (array) $order->address;
        $pieces = max(1, (int) $order->items->sum('quantity'));
        $cod = $order->payment_method === 'cod' && $order->payment_status !== 'paid' ? max(0, (int) $order->total) : 0;

        return new self(
            reference: (string) $order->number,
            consignee: [
                'name' => Carrier::cleanText($order->customer_name, 120),
                'phone' => Carrier::cleanText($order->phone, 25),
                'email' => filter_var($order->email, FILTER_VALIDATE_EMAIL) ? (string) $order->email : '',
                'city' => Carrier::cleanText($address['city'] ?? '', 80),
                'district' => Carrier::cleanText($address['district'] ?? '', 120),
                'street' => Carrier::cleanText($address['street'] ?? '', 160),
                'building' => Carrier::cleanText($address['building'] ?? '', 20),
                'postal_code' => Carrier::cleanText($address['postal_code'] ?? '', 10),
                'country' => 'SA',
            ],
            shipper: Config::shipper($config),
            pieces: $pieces,
            weight: $weight !== null && $weight > 0 ? round(min(1000, $weight), 3) : self::orderWeight($order, $config),
            cod: $cod,
            value: max(0, (int) $order->total),
            description: Carrier::cleanText($order->items->pluck('name')->implode('، '), 100) ?: (string) $order->number,
        );
    }

    /** Each item's product weight (or the default weight) times its quantity, in kilograms. */
    public static function orderWeight(Order $order, array $config): float
    {
        $order->loadMissing('items');
        $weights = Product::query()->whereKey($order->items->pluck('product_id')->filter()->all())->pluck('weight', 'id');

        return self::total($order->items->map(fn ($item) => [$weights[$item->product_id] ?? null, (int) $item->quantity])->all(), $config);
    }

    /**
     * @param  list<array{0: mixed, 1: int}>  $lines  [product weight or null, quantity]
     */
    public static function total(array $lines, array $config): float
    {
        $default = max(0.1, (float) ($config['default_weight'] ?? 1));
        $kilos = 0.0;

        foreach ($lines as [$weight, $quantity]) {
            $kilos += ((float) $weight > 0 ? (float) $weight : $default) * max(1, $quantity);
        }

        return round(max(0.1, min(1000, $kilos)), 3);
    }

    public static function addressLine(array $party): string
    {
        return trim(implode(' ', array_filter([$party['building'] ?? '', $party['street'] ?? '', $party['district'] ?? ''])));
    }
}
