<?php

namespace QalamPayments\Http;

use App\Core\Business\Currency;
use App\Http\Controllers\FrontendController;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use QalamPayments\Attempt;
use QalamPayments\Plugin;
use QalamPayments\Providers\Provider;
use QalamPayments\Reconcile;
use QalamPayments\Settle;
use QalamPayments\StoreGateway;
use QalamStore\Models\Order;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PaymentController extends Controller
{
    private const MAX_ATTEMPTS_PER_HOUR = 10;

    public function pay(Request $request, string $number): Response
    {
        FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $order = Order::query()->where('number', $number)->first();
        $token = $request->query('t');
        $provider = $order && ! config('qalam.demo.enabled') ? Plugin::instance()->provider((string) $order->payment_method) : null;

        if (! $provider || ! is_string($token) || ! hash_equals((string) $order->token, $token)) {
            return app(FrontendController::class)->notFound();
        }

        app()->setLocale($order->locale ?: app()->getLocale());
        Reconcile::lazy();

        if ($order->payment_status !== 'unpaid' || $order->status === 'cancelled' || (int) $order->total < $provider->minimum() || $this->savedCardCharging($order)) {
            return redirect()->to($order->url());
        }

        $brands = $provider->brands();
        $brand = null;

        if ($brands !== []) {
            $asked = $request->query('brand');
            $brand = is_string($asked) && isset($brands[$asked]) ? $asked : (count($brands) === 1 ? (string) array_key_first($brands) : null);

            if ($brand === null) {
                return response(view('qalam-payments::choose', [
                    'order' => $order,
                    'amount' => Currency::format((int) $order->total),
                    'choices' => array_map(fn (string $key) => ['label' => __('qalam-payments::messages.brand_'.$key), 'url' => $request->fullUrlWithQuery(['brand' => $key])], array_keys($brands)),
                ]));
            }
        }

        try {
            $attempt = Cache::lock('qalam-payments:pay:'.$order->id, 30)->block(20, fn () => $this->attempt($order, $provider, $brand));
        } catch (LockTimeoutException) {
            $attempt = null;
        }

        if (! $attempt instanceof Attempt) {
            return response(view('qalam-payments::error', ['order' => $order]), $attempt === 'busy' ? 429 : 502);
        }

        $page = $provider->page($attempt, $order);

        return $page !== null ? response($page) : redirect()->away((string) $attempt->url);
    }

    private function savedCardCharging(Order $order): bool
    {
        return Attempt::query()->where('order_id', $order->id)->where('brand', 'token')->whereIn('status', ['created', 'pending'])
            ->where('created_at', '>', now()->subHours(StoreGateway::TOKEN_HOURS))->exists();
    }

    /** An open checkout from the last few minutes, or a new one. Returns 'busy' after too many tries for one order. */
    private function attempt(Order $order, Provider $provider, ?string $brand): Attempt|string|null
    {
        $open = Attempt::query()->where('order_id', $order->id)->where('gateway', $provider->id())->where('brand', $brand)->whereIn('status', ['created', 'pending'])
            ->where('amount', (int) $order->total)->whereNotNull('remote_id')->where('created_at', '>', now()->subMinutes($provider->lifetime()))->latest('id')->first();

        if ($open) {
            return $open;
        }

        if (Attempt::query()->where('order_id', $order->id)->where('created_at', '>', now()->subHour())->count() >= self::MAX_ATTEMPTS_PER_HOUR) {
            return 'busy';
        }

        $attempt = Attempt::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'gateway' => $provider->id(),
            'brand' => $brand,
            'amount' => (int) $order->total,
            'currency' => Currency::code(),
        ]);

        try {
            $provider->create($attempt, $order);
        } catch (Throwable $e) {
            $attempt->update(['status' => 'failed']);
            Log::warning('Payment could not start', ['gateway' => $provider->id(), 'order' => $order->number, 'error' => $e->getMessage()]);

            return null;
        }

        return $attempt;
    }

    public function back(Request $request, string $uuid): Response
    {
        $attempt = Attempt::query()->where('uuid', $uuid)->first();
        $order = $attempt ? Order::query()->find($attempt->order_id) : null;

        if (! $attempt || ! $order) {
            FrontendController::bootLocale();

            return app(FrontendController::class)->notFound();
        }

        $hint = $request->query('order');
        $payment = $request->query('id');
        $state = $this->settle($attempt, ['order' => is_string($hint) ? $hint : '', 'id' => is_string($payment) ? $payment : '']);

        return redirect()->to($order->url().($state === 'paid' ? '' : '&payment='.($state === 'failed' ? 'failed' : 'pending')));
    }

    /** Answers 503 when the gateway could not be asked, so the gateway sends the webhook again. */
    public function webhook(Request $request, string $gateway): JsonResponse
    {
        $provider = Plugin::instance()->provider($gateway);
        $found = $provider?->locate((array) $request->json()->all());

        if ($found !== null) {
            $attempt = Attempt::query()->where('gateway', $gateway)
                ->when(isset($found['uuid']), fn ($q) => $q->where('uuid', $found['uuid']), fn ($q) => $q->where('remote_id', $found['remote_id']))
                ->first();

            if ($attempt && $this->settle($attempt, (array) ($found['hint'] ?? [])) === 'error') {
                return response()->json(['ok' => false], 503);
            }
        }

        return response()->json(['ok' => true]);
    }

    private function settle(Attempt $attempt, array $hint): string
    {
        if (in_array($attempt->status, ['paid', 'refunding', 'refunded'], true)) {
            return 'paid';
        }

        if (in_array($attempt->status, Settle::FINAL, true)) {
            return $attempt->status;
        }

        $provider = Plugin::instance()->provider($attempt->gateway);

        if (! $provider || $attempt->remote_id === null) {
            return 'failed';
        }

        try {
            return Settle::apply($attempt, $provider->verify($attempt, $hint));
        } catch (Throwable $e) {
            report($e);

            return 'error';
        }
    }
}
