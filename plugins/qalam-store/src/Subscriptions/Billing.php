<?php

namespace QalamStore\Subscriptions;

use App\Core\Business\Vat;
use App\Core\Business\VatCalculator;
use App\Core\Security\Secrets;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use QalamStore\Models\Order;
use QalamStore\Models\OrderItem;
use QalamStore\Models\Product;
use QalamStore\Models\ShippingZone;
use QalamStore\Models\Subscription;
use QalamStore\Payments\Gateways;
use QalamStore\Plugin;
use QalamStore\Pricing;
use QalamStore\Seller;
use QalamStore\Support\Money;
use RuntimeException;
use Throwable;

/**
 * Starts subscriptions from paid orders and renews them. On the due date a subscription gets the renewal
 * order of that period (at most one: orders are unique per subscription and period). A saved card is
 * charged; otherwise the customer is emailed a link to pay it with the store's payment methods. Still
 * unpaid after the grace period the subscription is past due, and after twice the grace period it expires.
 * A subscription that ends forgets its saved card, at the gateway too.
 */
final class Billing
{
    public const MAX_CHARGE_TRIES = 3;

    public static function plugin(): ?Plugin
    {
        $plugin = app(PluginManager::class)->instance('qalam-store');

        return $plugin instanceof Plugin ? $plugin : null;
    }

    public static function graceDays(): int
    {
        return max(1, min(60, (int) (self::plugin()?->setting('subscription_grace_days', 7) ?? 7)));
    }

    /** Runs when an order becomes paid: a first order starts its subscription, a renewal moves it on a period. */
    public static function paid(Order $order): void
    {
        if ($order->status === 'cancelled') {
            return;
        }

        if ($order->subscription_id !== null && (int) $order->renewal_period > 0) {
            self::renewed($order);
        } elseif ($order->subscription_id === null && is_array($order->subscription_terms)) {
            self::start($order);
        }
    }

    private static function start(Order $order): void
    {
        $terms = $order->subscription_terms;

        if (! Interval::valid($terms['interval'] ?? null)) {
            return;
        }

        $now = CarbonImmutable::now();
        $trial = max(0, (int) ($terms['trial_days'] ?? 0));
        $values = [
            'product_id' => $terms['product_id'] ?? null,
            'variant_id' => $terms['variant_id'] ?? null,
            'name' => mb_substr((string) ($terms['name'] ?? ''), 0, 200),
            'sku' => $terms['sku'] ?? null,
            'quantity' => 1,
            'price' => (int) ($terms['price'] ?? 0),
            'interval' => (string) $terms['interval'],
            'renewals_limit' => isset($terms['renewals']) && (int) $terms['renewals'] > 0 ? (int) $terms['renewals'] : null,
            'status' => 'active',
            'next_payment_at' => $trial > 0 ? $now->addDays($trial) : Interval::add($now, (string) $terms['interval']),
            'payment_method' => (string) $order->payment_method,
            'customer_name' => (string) $order->customer_name,
            'email' => $order->email,
            'phone' => (string) $order->phone,
            'address' => (array) $order->address,
            'locale' => $order->locale,
        ];

        try {
            $subscription = Subscription::query()->firstOrCreate(['original_order_id' => $order->id], $values);
        } catch (UniqueConstraintViolationException) {
            $subscription = Subscription::query()->where('original_order_id', $order->id)->firstOrFail();
        }

        Order::query()->whereKey($order->id)->update(['subscription_id' => $subscription->id, 'renewal_period' => 0]);
        $order->setAttribute('subscription_id', $subscription->id)->setAttribute('renewal_period', 0);
        $order->syncOriginalAttributes(['subscription_id', 'renewal_period']);

        if ($subscription->wasRecentlyCreated) {
            Hooks::doAction('qalam-store.subscription_started', $subscription, $order);
        }
    }

    private static function renewed(Order $order): void
    {
        $subscription = DB::transaction(function () use ($order) {
            $subscription = Subscription::query()->whereKey($order->subscription_id)->lockForUpdate()->first();

            if (! $subscription || (int) $order->renewal_period <= $subscription->renewals_count) {
                return null;
            }

            $reopen = in_array($subscription->status, ['active', 'past_due', 'expired'], true);
            $next = Interval::add($subscription->next_payment_at ?? now(), $subscription->interval);

            if (in_array($subscription->status, ['past_due', 'expired'], true) && ! $next->isFuture()) {
                $next = Interval::add(now(), $subscription->interval);
            }

            $subscription->update([
                'renewals_count' => (int) $order->renewal_period,
                'next_payment_at' => $next,
                'status' => $reopen ? 'active' : $subscription->status,
                'ended_at' => $reopen ? null : $subscription->ended_at,
                'charge_tries' => 0,
                'last_charge_at' => null,
            ]);

            return $subscription;
        });

        if ($subscription) {
            DB::afterCommit(function () use ($subscription, $order) {
                Notices::send('paid', $subscription, $order);
                Hooks::doAction('qalam-store.subscription_renewed', $subscription, $order);
            });
        }
    }

    /** The scheduled run: every subscription due now. Returns how many were handled. */
    public static function run(int $limit = 200): int
    {
        $handled = 0;
        $ids = Subscription::query()->whereIn('status', ['active', 'past_due'])->whereNotNull('next_payment_at')
            ->where('next_payment_at', '<=', now())->orderBy('next_payment_at')->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            try {
                $handled += self::process((int) $id) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $handled;
    }

    public static function process(int $id): bool
    {
        $lock = Cache::lock('qalam-store:subscription:'.$id, 300);

        if (! $lock->get()) {
            return false;
        }

        try {
            return self::step($id);
        } finally {
            $lock->release();
        }
    }

    private static function step(int $id): bool
    {
        [$subscription, $order] = DB::transaction(function () use ($id) {
            $subscription = Subscription::query()->whereKey($id)->lockForUpdate()->first();

            if (! $subscription || ! in_array($subscription->status, ['active', 'past_due'], true) || ! $subscription->next_payment_at || $subscription->next_payment_at->isFuture()) {
                return [null, null];
            }

            $period = $subscription->renewals_count + 1;
            $order = Order::query()->where('subscription_id', $subscription->id)->where('renewal_period', $period)->first();

            if ($order) {
                return [$subscription, $order];
            }

            if ($subscription->cancel_at_period_end) {
                $subscription->update(['status' => 'cancelled', 'ended_at' => now()]);

                return [$subscription, 'cancelled'];
            }

            if ($subscription->renewals_limit !== null && $subscription->renewals_count >= $subscription->renewals_limit) {
                $subscription->update(['status' => 'expired', 'ended_at' => now()]);

                return [$subscription, 'completed'];
            }

            return [$subscription, self::renewalOrder($subscription, $period)];
        });

        if (! $subscription) {
            return false;
        }

        if ($order === 'cancelled') {
            self::forgetCard($subscription);
            Hooks::doAction('qalam-store.subscription_cancelled', $subscription);

            return true;
        }

        if ($order === 'completed') {
            self::forgetCard($subscription);
            Notices::send('expired', $subscription, null, ['reason' => 'completed']);
            Hooks::doAction('qalam-store.subscription_expired', $subscription);

            return true;
        }

        if ($order->payment_status === 'paid') {
            return false;
        }

        $period = (int) $order->renewal_period;
        $due = CarbonImmutable::instance($subscription->next_payment_at);
        $grace = self::graceDays();

        if ($order->status === 'cancelled' || now()->greaterThanOrEqualTo($due->addDays(2 * $grace))) {
            self::expire($subscription, $order);

            return true;
        }

        if ($order->wasRecentlyCreated) {
            Hooks::doAction('qalam-store.subscription_renewal_due', $subscription, $order);
        }

        $charged = null;

        if ($subscription->hasCard() && $subscription->charge_tries < self::MAX_CHARGE_TRIES
            && (! $subscription->last_charge_at || $subscription->last_charge_at->lessThanOrEqualTo(now()->subHours(20)))) {
            $charged = self::charge($subscription, $order);

            if ($charged === 'paid' || $order->fresh()?->payment_status === 'paid') {
                return true;
            }

            if ($charged === 'failed') {
                Subscription::query()->whereKey($subscription->id)->where('status', 'active')->update(['status' => 'past_due']);

                if (Notices::once($subscription, $period.':failed')) {
                    Hooks::doAction('qalam-store.subscription_payment_failed', $subscription, $order);
                }

                Notices::deliver($subscription, $period.':failed-mail', 'failed', $order);
            }

            if ($charged === 'action_required') {
                Subscription::query()->whereKey($subscription->id)->update(['charge_tries' => self::MAX_CHARGE_TRIES]);
            }
        }

        if (! $subscription->hasCard() || in_array($charged, ['unsupported', 'action_required'], true)) {
            Notices::deliver($subscription, $period.':due', 'due', $order);
        }

        if (now()->greaterThanOrEqualTo($due->addDays($grace))) {
            Subscription::query()->whereKey($subscription->id)->where('status', 'active')->update(['status' => 'past_due']);

            if (Notices::once($subscription, $period.':overdue')) {
                Hooks::doAction('qalam-store.subscription_payment_failed', $subscription, $order);
            }

            Notices::deliver($subscription, $period.':overdue-mail', 'overdue', $order);
        }

        return true;
    }

    /**
     * Charges the saved card for the renewal order: 'paid', 'failed', 'pending', 'unsupported', or
     * 'action_required' when the gateway needs the customer (3-D Secure) and the pay link should be sent.
     */
    private static function charge(Subscription $subscription, Order $order): string
    {
        $plugin = self::plugin();
        $gateway = $plugin ? Gateways::find($plugin, (string) $subscription->card_gateway) : null;
        $card = json_decode((string) Secrets::decrypt((string) $subscription->card_token), true);

        if (! $gateway || ! method_exists($gateway, 'chargeSaved') || ! is_array($card)) {
            return 'unsupported';
        }

        if ($order->payment_method !== $subscription->card_gateway) {
            if (self::paymentOpen($order)) {
                return 'pending';
            }

            if (! self::reprice($order, (string) $subscription->card_gateway)) {
                return 'pending';
            }

            if ($order->fresh()?->payment_status === 'paid') {
                return 'paid';
            }
        }

        $subscription->forceFill(['charge_tries' => $subscription->charge_tries + 1, 'last_charge_at' => now()])->save();

        try {
            $result = (string) $gateway->chargeSaved($order->fresh(), $card);
        } catch (Throwable $e) {
            report($e);
            $result = 'pending';
        }

        return in_array($result, ['paid', 'failed', 'pending', 'unsupported', 'action_required'], true) ? $result : 'pending';
    }

    /** Whether a payment for the order, started with its own gateway, may still go through. */
    public static function paymentOpen(Order $order): bool
    {
        $plugin = self::plugin();
        $gateway = $plugin ? Gateways::find($plugin, (string) $order->payment_method) : null;

        return $gateway !== null && method_exists($gateway, 'paymentOpen') && (bool) $gateway->paymentOpen($order);
    }

    private static function expire(Subscription $subscription, Order $order): void
    {
        $expired = DB::transaction(function () use ($subscription, $order) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if ($locked && $locked->payment_status === 'paid') {
                return false;
            }

            if ($locked && $locked->status !== 'cancelled') {
                $locked->update(['status' => 'cancelled']);
                $locked->load('items')->restock();
            }

            return Subscription::query()->whereKey($subscription->id)->whereIn('status', ['active', 'past_due'])->update(['status' => 'expired', 'ended_at' => now()]) === 1;
        });

        if (! $expired) {
            return;
        }

        self::forgetCard($subscription->fresh());

        if (Notices::once($subscription, $order->renewal_period.':expired')) {
            Hooks::doAction('qalam-store.subscription_expired', $subscription);
        }

        Notices::deliver($subscription, $order->renewal_period.':expired-mail', 'expired', $order, ['reason' => 'unpaid']);
    }

    /** The renewal order for one period, priced like a store order with the subscription's own price. */
    private static function renewalOrder(Subscription $subscription, int $period): Order
    {
        $plugin = self::plugin();
        $method = $subscription->hasCard() ? (string) $subscription->card_gateway : (string) $subscription->payment_method;

        if ($method === 'balance') {
            $method = $plugin ? (array_values(Gateways::available($plugin))[0] ?? null)?->id() ?? 'bank' : 'bank';
        }

        $download = OrderItem::query()->where('order_id', $subscription->original_order_id)->whereNotNull('product_id')->value('download_id');
        $amounts = self::amounts($subscription->price, $subscription->quantity, $method, (array) $subscription->address, $download !== null);
        $seller = $plugin ? Seller::details($plugin) : ['name' => '', 'vat' => ''];
        $order = Order::query()->create([
            'status' => 'pending',
            'payment_method' => $method,
            'payment_status' => 'unpaid',
            'customer_name' => $subscription->customer_name,
            'email' => $subscription->email,
            'phone' => $subscription->phone,
            'address' => (array) $subscription->address,
            'subtotal' => $amounts['subtotal'],
            'discount' => 0,
            'shipping' => $amounts['shipping'],
            'fees' => $amounts['fees'],
            'vat' => $amounts['vat'],
            'total' => $amounts['total'],
            'vat_rate' => $amounts['rate'],
            'prices_include_vat' => $amounts['inclusive'],
            'seller_name' => $seller['name'],
            'seller_vat' => $seller['vat'] ?: null,
            'locale' => $subscription->locale,
            'subscription_id' => $subscription->id,
            'renewal_period' => $period,
            'admin_notes' => __('qalam-store::subscriptions.renewal_note', ['number' => $subscription->number(), 'period' => $period]),
        ]);
        $order->items()->create([
            'product_id' => $subscription->product_id, 'variant_id' => $subscription->variant_id, 'name' => $subscription->name, 'sku' => $subscription->sku,
            'unit_price' => $subscription->price, 'quantity' => $subscription->quantity, 'total' => $amounts['subtotal'], 'discount' => 0, 'download_id' => $download,
        ]);

        if ($subscription->product_id && Product::query()->whereKey($subscription->product_id)->exists()) {
            Product::moveStock((int) $subscription->product_id, $subscription->variant_id ? (int) $subscription->variant_id : null, -$subscription->quantity);
        }

        self::prepay($subscription, $order);

        if ($order->due() <= 0) {
            $order->update(['payment_status' => 'paid', 'paid_at' => now(), 'payment_reference' => (int) $order->prepaid > 0 ? 'balance' : 'free', 'status' => 'processing']);
        }

        return $order;
    }

    /**
     * Lets balances pay what they can of a renewal order (the qalam-store.renewal.tenders filter, then the
     * same claim filter as checkout) before any saved card is charged. The claims run in a savepoint: if
     * any of them fails, none is kept and the renewal is billed as usual.
     */
    private static function prepay(Subscription $subscription, Order $order): void
    {
        if ((int) $order->total <= 0) {
            return;
        }

        [$rows] = Pricing::rows(Hooks::applyTypedFilters('array', 'qalam-store.renewal.tenders', [], $subscription, $order), 'tender', (int) $order->total);

        if ($rows === []) {
            return;
        }

        try {
            DB::transaction(function () use ($order, $rows) {
                $claimed = Hooks::applyTypedFilters('array', 'qalam-store.checkout.claim', array_map(fn (array $row) => $row + ['claimed' => false], $rows), $order, ['renewal' => true, 'email' => (string) $order->email, 'phone' => (string) $order->phone]);

                if (count($claimed) !== count($rows) || collect($claimed)->contains(fn ($row) => ! is_array($row) || isset($row['error']) || ($row['claimed'] ?? false) !== true)) {
                    throw new RuntimeException('renewal balance');
                }

                $order->update(['adjustments' => $rows, 'prepaid' => array_sum(array_column($rows, 'amount'))]);
            });
        } catch (RuntimeException) {
            $order->refresh();
        }
    }

    /** The order totals for one subscription line: shipping by the city's zone, the cash on delivery fee and VAT as at checkout. */
    public static function amounts(int $unit, int $quantity, string $method, array $address, bool $digital, ?int $shipping = null): array
    {
        $plugin = self::plugin();
        $subtotal = $unit * $quantity;

        if ($shipping === null) {
            $zone = ShippingZone::forCity(isset($address['city']) ? (string) $address['city'] : null);
            $fee = $zone ? (int) $zone->fee : Money::fromInput($plugin?->setting('shipping_fee', 25) ?? 25);
            $freeOver = $zone?->free_over ?? Money::fromInput($plugin?->setting('free_shipping_over', 0) ?? 0);
            $shipping = $digital || ($freeOver > 0 && $subtotal >= $freeOver) ? 0 : $fee;
        }

        $fees = $method === 'cod' ? Money::fromInput($plugin?->setting('cod_fee', 0) ?? 0) : 0;
        $rate = Vat::rate();
        $inclusive = Vat::inclusive();
        $vat = $rate > 0 && $subtotal + $shipping + $fees > 0
            ? VatCalculator::document(Pricing::vatLines([['quantity' => $quantity, 'unit' => $unit, 'total' => $subtotal]], $shipping, $fees), $rate, $inclusive)['vat']
            : 0;
        $gross = $subtotal + $shipping + $fees;

        return ['subtotal' => $subtotal, 'shipping' => $shipping, 'fees' => $fees, 'vat' => $vat, 'total' => $inclusive ? $gross : $gross + $vat, 'rate' => $rate, 'inclusive' => $inclusive];
    }

    /**
     * Changes how an unpaid renewal order is paid, with the cash on delivery fee and VAT worked out again.
     * Balances that paid part of it never pay more than the new total: what they paid over it goes back
     * through the qalam-store.checkout.release filter in the same transaction, and an order they now pay
     * in full is marked paid with no gateway. False, with nothing changed, when a balance cannot take its
     * share back.
     */
    public static function reprice(Order $order, string $method): bool
    {
        $item = $order->items()->first();

        if (! $item || $order->payment_status !== 'unpaid' || $order->payment_method === $method) {
            return true;
        }

        $amounts = self::amounts((int) $item->unit_price, (int) $item->quantity, $method, (array) $order->address, true, (int) $order->shipping);

        try {
            DB::transaction(function () use ($order, $method, $amounts) {
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

                if (! $locked || $locked->payment_status !== 'unpaid') {
                    throw new RuntimeException('renewal reprice');
                }

                [$adjustments, $prepaid] = self::release($locked, (int) $amounts['total']);
                $locked->update(['payment_method' => $method, 'fees' => $amounts['fees'], 'vat' => $amounts['vat'], 'total' => $amounts['total'], 'adjustments' => $adjustments, 'prepaid' => $prepaid]);
            });
        } catch (RuntimeException) {
            $order->refresh();

            return false;
        }

        $order->refresh();

        if ($order->payment_status === 'unpaid' && (int) $order->prepaid > 0 && $order->due() <= 0) {
            $order->update(['payment_status' => 'paid', 'paid_at' => now(), 'payment_reference' => 'balance', 'status' => 'processing']);
        }

        return true;
    }

    /**
     * The order's adjustment rows and prepaid amount once its "paid by" rows are cut to the new total,
     * the last row first. The cut parts go back through the release filter, which must release every one.
     */
    private static function release(Order $order, int $total): array
    {
        $adjustments = (array) $order->adjustments;
        $excess = (int) $order->prepaid - $total;
        $released = [];

        for ($i = count($adjustments) - 1; $i >= 0 && $excess > 0; $i--) {
            $row = $adjustments[$i];

            if (! is_array($row) || ($row['kind'] ?? null) !== 'tender' || (int) ($row['amount'] ?? 0) <= 0) {
                continue;
            }

            $take = min($excess, (int) $row['amount']);
            $excess -= $take;
            $released[] = ['amount' => $take, 'released' => false] + $row;
            $adjustments[$i]['amount'] = (int) $row['amount'] - $take;
        }

        if ($released !== []) {
            $done = Hooks::applyTypedFilters('array', 'qalam-store.checkout.release', $released, $order);

            if (count($done) !== count($released) || collect($done)->contains(fn ($row) => ! is_array($row) || ($row['released'] ?? false) !== true)) {
                throw new RuntimeException('renewal release');
            }
        }

        $adjustments = array_values(array_filter($adjustments, fn ($row) => ! is_array($row) || ($row['kind'] ?? null) !== 'tender' || (int) ($row['amount'] ?? 0) > 0));
        $prepaid = array_sum(array_map(fn ($row) => (int) $row['amount'], array_filter($adjustments, fn ($row) => is_array($row) && ($row['kind'] ?? null) === 'tender')));

        return [$adjustments ?: null, min($prepaid, max(0, $total))];
    }

    /** Keeps the token of the card that paid a subscription order, for the renewals. Never card details. */
    public static function rememberCard(Order $order, string $gateway, array $card): void
    {
        $subscription = $order->subscription_id ? Subscription::query()->find($order->subscription_id) : null;

        if (! $subscription || $subscription->ended() || $card === []) {
            return;
        }

        $subscription->forceFill([
            'card_gateway' => $gateway,
            'card_token' => Secrets::encrypt((string) json_encode($card)),
            'payment_method' => $gateway,
            'charge_tries' => 0,
        ])->save();
    }

    /** Removes the saved card here and, when the gateway allows it, at the gateway too. */
    public static function forgetCard(Subscription $subscription): void
    {
        if (! $subscription->hasCard()) {
            return;
        }

        $plugin = self::plugin();
        $gateway = $plugin ? Gateways::find($plugin, (string) $subscription->card_gateway) : null;
        $card = json_decode((string) Secrets::decrypt((string) $subscription->card_token), true);

        if ($gateway && method_exists($gateway, 'forgetCard') && is_array($card)) {
            try {
                $gateway->forgetCard($card);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $subscription->forceFill(['card_gateway' => null, 'card_token' => null, 'charge_tries' => 0])->save();
    }

    /**
     * Cancels the subscription. The customer's cancel takes effect at the end of the paid period; one that is
     * past due, on hold, or cancelled by staff ($now) ends at once and its unpaid renewal order is cancelled.
     */
    public static function cancel(Subscription $subscription, bool $now = false): bool
    {
        $result = DB::transaction(function () use ($subscription, $now) {
            $locked = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->first();

            if (! $locked || $locked->ended() || (! $now && $locked->cancel_at_period_end)) {
                return null;
            }

            $open = $locked->openRenewal();

            if (! $now && $locked->status === 'active' && ! $open) {
                $locked->update(['cancel_at_period_end' => true]);

                return 'period_end';
            }

            if ($open) {
                $order = Order::query()->whereKey($open->id)->lockForUpdate()->first();

                if ($order && $order->payment_status !== 'paid' && $order->status !== 'cancelled') {
                    $order->update(['status' => 'cancelled']);
                    $order->load('items')->restock();
                }
            }

            $locked->update(['status' => 'cancelled', 'ended_at' => now(), 'cancel_at_period_end' => false]);

            return 'now';
        });

        if ($result === null) {
            return false;
        }

        $subscription->refresh();

        if ($result === 'now') {
            self::forgetCard($subscription);
        }

        Notices::send('cancelled', $subscription, null, ['at_period_end' => $result === 'period_end']);
        Hooks::doAction('qalam-store.subscription_cancelled', $subscription);

        return true;
    }

    public static function hold(Subscription $subscription): bool
    {
        return Subscription::query()->whereKey($subscription->id)->whereIn('status', ['active', 'past_due'])->update(['status' => 'on_hold']) === 1;
    }

    public static function resume(Subscription $subscription): bool
    {
        $next = $subscription->next_payment_at && $subscription->next_payment_at->isFuture() ? $subscription->next_payment_at : now();

        return Subscription::query()->whereKey($subscription->id)->where('status', 'on_hold')->update(['status' => 'active', 'next_payment_at' => $next]) === 1;
    }

    public static function reschedule(Subscription $subscription, DateTimeInterface $at): bool
    {
        return ! $subscription->ended() && Subscription::query()->whereKey($subscription->id)->update(['next_payment_at' => CarbonImmutable::instance($at)]) === 1;
    }
}
