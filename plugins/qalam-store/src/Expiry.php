<?php

namespace QalamStore;

use App\Plugins\PluginManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use QalamStore\Models\Order;
use Throwable;

/**
 * Stock is reserved when an order is placed, before bank transfer or cash on delivery is paid.
 * Orders still "pending" and unpaid after the configured number of hours are cancelled and their
 * stock returned, so abandoned or scripted orders cannot keep products sold out. Cash on delivery
 * orders have their own limit: one that staff have not confirmed in that time is cancelled too.
 * Subscription renewal orders follow the subscription's grace period instead (Subscriptions\Billing).
 */
final class Expiry
{
    public static function hours(): int
    {
        $plugin = app(PluginManager::class)->instance('qalam-store');

        return max(0, (int) ($plugin?->setting('unpaid_expiry_hours', 72) ?? 72));
    }

    public static function codHours(): int
    {
        $plugin = app(PluginManager::class)->instance('qalam-store');

        return max(0, (int) ($plugin?->setting('cod_expiry_hours', 72) ?? 72));
    }

    public static function run(): int
    {
        $count = 0;

        foreach (['!=' => self::hours(), '=' => self::codHours()] as $operator => $hours) {
            if ($hours > 0) {
                $count += self::expire($operator, $hours);
            }
        }

        return $count;
    }

    private static function expire(string $operator, int $hours): int
    {
        $count = 0;

        Order::query()->where('status', 'pending')->where('payment_status', 'unpaid')->where('payment_method', $operator, 'cod')->whereNull('subscription_id')
            ->where('created_at', '<', now()->subHours($hours))
            ->orderBy('id')->limit(500)->pluck('id')
            ->each(function (int $id) use (&$count) {
                DB::transaction(function () use ($id, &$count) {
                    // Re-read under lock so staff action (or another run) in between wins.
                    $order = Order::query()->whereKey($id)->lockForUpdate()->first();

                    if (! $order || $order->status !== 'pending' || $order->payment_status !== 'unpaid') {
                        return;
                    }

                    $order->update(['status' => 'cancelled']);
                    $order->load('items')->restock();
                    $count++;
                });
            });

        return $count;
    }

    /** Runs at most every 15 minutes from store pages, for sites whose cron job is missing. */
    public static function lazy(): void
    {
        try {
            if ((self::hours() > 0 || self::codHours() > 0) && Cache::add('qalam-store:expire-unpaid', 1, now()->addMinutes(15))) {
                self::run();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
