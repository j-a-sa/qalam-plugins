<?php

namespace QalamPayments;

use Illuminate\Support\Facades\Cache;
use QalamStore\Models\Order;
use Throwable;

/**
 * Asks the gateways about checkouts that never reported back: a shopper who paid and closed the
 * page before returning (HyperPay sends no webhook), or a webhook that failed. Runs from the
 * scheduler every five minutes, and after a page response on sites without a cron job, so a paid
 * order is settled before the store's unpaid-order expiry cancels it.
 */
final class Reconcile
{
    public static function run(int $limit = 50): int
    {
        $plugin = Plugin::instance();
        $settled = 0;

        $attempts = Attempt::query()->whereIn('status', ['created', 'pending'])->whereNotNull('remote_id')
            ->where('created_at', '>', now()->subDays(3))->where('created_at', '<', now()->subMinutes(2))
            ->whereIn('order_id', Order::query()->where('payment_status', 'unpaid')->select('id'))
            ->orderBy('id')->limit($limit * 3)->get();

        foreach ($attempts as $attempt) {
            if ($limit <= 0) {
                break;
            }

            $provider = $plugin->provider($attempt->gateway);

            if (! $provider || ! Cache::add('qalam-payments:sweep:'.$attempt->id, 1, 600)) {
                continue;
            }

            $limit--;

            try {
                $settled += Settle::apply($attempt, $provider->verify($attempt)) === 'paid' ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $settled;
    }

    /** At most every 10 minutes, after the response has been sent. */
    public static function lazy(): void
    {
        try {
            if (Cache::add('qalam-payments:sweep-lazy', 1, 600)) {
                \Illuminate\Support\defer(fn () => self::run(10));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The order's newest open checkouts, each at most every 20 seconds, when the shopper views the order. */
    public static function order(Order $order, Providers\Provider $provider): string
    {
        $attempts = Attempt::query()->where('order_id', $order->id)->where('gateway', $provider->id())->whereIn('status', ['created', 'pending'])
            ->whereNotNull('remote_id')->where('created_at', '>', now()->subDays(3))->latest('id')->limit(2)->get();

        foreach ($attempts as $attempt) {
            if (! Cache::add('qalam-payments:check:'.$attempt->id, 1, 20)) {
                continue;
            }

            try {
                if (Settle::apply($attempt, $provider->verify($attempt)) === 'paid') {
                    return 'paid';
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return '';
    }
}
