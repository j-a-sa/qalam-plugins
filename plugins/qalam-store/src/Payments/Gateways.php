<?php

namespace QalamStore\Payments;

use App\Plugins\Hooks;
use QalamStore\Plugin;

final class Gateways
{
    public static function all(Plugin $plugin): array
    {
        $gateways = (array) Hooks::applyFilters('qalam-store.gateways', [new BankTransfer($plugin), new CashOnDelivery($plugin)], $plugin);
        $keyed = [];

        foreach ($gateways as $gateway) {
            if ($gateway instanceof Gateway) {
                $keyed[$gateway->id()] = $gateway;
            }
        }

        return $keyed;
    }

    public static function available(Plugin $plugin): array
    {
        return array_filter(self::all($plugin), fn (Gateway $g) => $g->available());
    }

    public static function find(Plugin $plugin, ?string $id): ?Gateway
    {
        return self::all($plugin)[(string) $id] ?? null;
    }
}
