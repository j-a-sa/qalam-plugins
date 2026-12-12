<?php

namespace QalamStore\Shipping;

/** The shipping companies the store can create shipments with. */
final class Carriers
{
    public const IDS = ['smsa', 'aramex'];

    /** @return array<string, Carrier> */
    public static function all(?array $config = null): array
    {
        $config ??= Config::resolved();

        return ['smsa' => new Smsa($config), 'aramex' => new Aramex($config)];
    }

    public static function find(?string $id, ?array $config = null): ?Carrier
    {
        return in_array($id, self::IDS, true) ? self::all($config)[$id] : null;
    }

    /** @return array<string, Carrier> */
    public static function enabled(?array $config = null): array
    {
        return array_filter(self::all($config), fn (Carrier $carrier) => $carrier->enabled());
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return ['smsa' => __('qalam-store::shipping.smsa'), 'aramex' => __('qalam-store::shipping.aramex')];
    }
}
