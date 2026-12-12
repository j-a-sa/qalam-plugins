<?php

namespace QalamPayments;

use QalamPayments\Providers\Provider;
use QalamStore\Models\Order;
use QalamStore\Payments\Gateway;
use Symfony\Component\HttpFoundation\Response;

class StoreGateway implements Gateway
{
    public function __construct(private Provider $provider) {}

    public function id(): string
    {
        return $this->provider->id();
    }

    public function label(): string
    {
        return __('qalam-payments::messages.label');
    }

    /** For staff only, e.g. "Card via Moyasar" in the order list. */
    public function adminLabel(): string
    {
        return __('qalam-payments::messages.admin_method', ['gateway' => $this->provider->name()]);
    }

    public function description(): string
    {
        return __('qalam-payments::messages.description').($this->provider->testing() ? ' '.__('qalam-payments::messages.test_mode') : '');
    }

    public function available(): bool
    {
        return ! config('qalam.demo.enabled') && Plugin::instance()->active() === $this->id() && $this->provider->configured();
    }

    /** Sends the shopper to pay. An order that costs nothing (a full discount) needs no card and is marked paid. */
    public function start(Order $order): ?Response
    {
        if ((int) $order->total <= 0) {
            $order->update(['payment_status' => 'paid', 'paid_at' => now(), 'payment_reference' => 'free', 'status' => $order->status === 'pending' ? 'processing' : $order->status]);

            return null;
        }

        return (int) $order->total < $this->provider->minimum() ? null : redirect()->to($this->payUrl($order));
    }

    public function instructions(Order $order): string
    {
        if ($order->payment_status !== 'unpaid' || $order->status === 'cancelled' || ! $this->provider->configured()) {
            return '';
        }

        $onOrderPage = request()->routeIs('qalam-store.order');

        if ($onOrderPage) {
            Reconcile::lazy();

            if (Reconcile::order($order, $this->provider) === 'paid') {
                return '<p>'.e(__('qalam-payments::messages.payment_received')).'</p>';
            }
        }

        if ((int) $order->total < $this->provider->minimum()) {
            return '<p>'.e(__('qalam-payments::messages.amount_too_small')).'</p>';
        }

        $state = request()->query('payment');

        return view('qalam-payments::instructions', [
            'url' => $this->payUrl($order),
            'message' => $onOrderPage && in_array($state, ['failed', 'pending'], true) ? __('qalam-payments::messages.payment_'.$state) : '',
        ])->render();
    }

    /** Card refunds through the gateway's API (Moyasar, Tap, HyperPay); Geidea refunds stay in its own dashboard. */
    public function canRefund(Order $order): bool
    {
        return $this->provider->refunds() && $this->paidAttempt($order) !== null;
    }

    public function refund(Order $order): true|string
    {
        $attempt = $this->paidAttempt($order);

        if (! $attempt || ! $this->provider->refunds() || Attempt::query()->whereKey($attempt->id)->where('status', 'paid')->update(['status' => 'refunding']) !== 1) {
            return 'unsupported';
        }

        try {
            $error = $this->provider->refund($attempt);
        } catch (\Throwable $e) {
            report($e);
            $error = 'connection';
        }

        if ($error !== null) {
            Attempt::query()->whereKey($attempt->id)->update(['status' => 'paid']);

            return $error;
        }

        $attempt->update(['status' => 'refunded']);
        $notes = trim(trim((string) $order->admin_notes)."\n".__('qalam-payments::messages.note_refunded', ['amount' => \App\Core\Business\Currency::format((int) $attempt->amount)]));
        $order->forceFill(['admin_notes' => mb_substr($notes, -1000)])->saveQuietly();

        return true;
    }

    /** Hours a saved card charge may wait for the customer (3-D Secure) before the renewal goes to the pay link instead. */
    public const TOKEN_HOURS = 19;

    /**
     * Charges a subscription renewal on the card the gateway saved: 'paid', 'failed', 'pending', 'unsupported',
     * or 'action_required' when an earlier charge still waits for the customer and the pay link should be sent.
     * Nothing is charged while any payment for the order may still go through. The charge counts only after
     * the gateway confirms it when asked (Verified, Settle), like any other payment.
     */
    public function chargeSaved(Order $order, array $card): string
    {
        if (! $this->provider->chargesSavedCards() || (int) $order->total < $this->provider->minimum()) {
            return 'unsupported';
        }

        if ($order->payment_status === 'paid') {
            return 'paid';
        }

        $stale = Attempt::query()->where('order_id', $order->id)->where('brand', 'token')->whereIn('status', ['created', 'pending'])
            ->where('created_at', '<=', now()->subHours(self::TOKEN_HOURS))->where('created_at', '>', now()->subDays(3))->get();

        if ($stale->isNotEmpty()) {
            foreach ($stale as $attempt) {
                try {
                    if (Settle::apply($attempt, $this->provider->verify($attempt)) === 'paid') {
                        return 'paid';
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            Attempt::query()->whereKey($stale->modelKeys())->whereIn('status', ['created', 'pending'])->update(['status' => 'failed']);

            return 'action_required';
        }

        if ($this->paymentOpen($order)) {
            return 'pending';
        }

        $attempt = Attempt::query()->create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'order_id' => $order->id,
            'gateway' => $this->provider->id(),
            'brand' => 'token',
            'amount' => (int) $order->total,
            'currency' => \App\Core\Business\Currency::code(),
        ]);

        try {
            $this->provider->charge($attempt, $order, $card);
        } catch (PaymentPending $e) {
            Attempt::query()->whereKey($attempt->id)->update(['status' => 'pending']);
            \Illuminate\Support\Facades\Log::warning('Saved card charge not answered', ['gateway' => $this->provider->id(), 'order' => $order->number, 'error' => $e->getMessage()]);

            return 'pending';
        } catch (\Throwable $e) {
            $attempt->update(['status' => 'failed']);
            \Illuminate\Support\Facades\Log::warning('Saved card charge refused', ['gateway' => $this->provider->id(), 'order' => $order->number, 'error' => $e->getMessage()]);

            return 'failed';
        }

        try {
            $state = Settle::apply($attempt->fresh(), $this->provider->verify($attempt->fresh()));
        } catch (\Throwable $e) {
            report($e);

            return 'pending';
        }

        return in_array($state, ['paid', 'failed'], true) ? $state : 'pending';
    }

    /**
     * Whether a payment for the order may still go through: a checkout opened within the gateway's lifetime
     * (and its expiry margin), or a saved card charge still waiting. The store then leaves the order's amount
     * and payment method alone and charges nothing more.
     */
    public function paymentOpen(Order $order): bool
    {
        return Attempt::query()->where('order_id', $order->id)->whereIn('status', ['created', 'pending'])
            ->where(fn ($q) => $q->where('created_at', '>', now()->subMinutes($this->provider->lifetime() + 10))
                ->orWhere(fn ($q) => $q->where('brand', 'token')->where('created_at', '>', now()->subHours(self::TOKEN_HOURS))))
            ->exists();
    }

    public function forgetCard(array $card): bool
    {
        return $this->provider->forget($card);
    }

    private function paidAttempt(Order $order): ?Attempt
    {
        return Attempt::query()->where('order_id', $order->id)->where('gateway', $this->id())->where('status', 'paid')->latest('id')->first();
    }

    private function payUrl(Order $order): string
    {
        return route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]);
    }
}
