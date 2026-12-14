<?php

namespace QalamStore\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use App\Themes\ThemeRenderer;
use QalamStore\Models\Order;
use QalamStore\Models\OrderItem;
use QalamStore\Models\Review;
use QalamStore\Models\Subscription;
use QalamStore\Payments\Gateways;
use QalamStore\Subscriptions\Billing;
use QalamStore\Subscriptions\Terms;
use QalamStore\Support\Money;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a customer can do from their order link: download digital products and review what they bought.
 * A subscription has a secret link of its own, in its orders and emails, to see, pay and cancel it.
 */
class CustomerController
{
    public function download(Request $request, string $number, int $item): Response
    {
        FrontendController::bootLocale();
        $order = self::order($number, $request->query('t'));
        $line = $order ? OrderItem::query()->where('order_id', $order->id)->whereKey($item)->first() : null;
        $file = $line?->download_id && class_exists(\QalamDownloads\Models\File::class) ? \QalamDownloads\Models\File::query()->find($line->download_id) : null;

        if (! $order || ! $file || ! $order->downloadsOpen()) {
            return app(FrontendController::class)->notFound();
        }

        $key = 'qalam-store-download:'.$order->id.':'.$line->id;

        if (RateLimiter::tooManyAttempts($key, 20)) {
            abort(429);
        }

        RateLimiter::hit($key, 86400);
        \QalamDownloads\Models\File::query()->whereKey($file->id)->increment('downloads', 1, ['last_downloaded_at' => now()]);

        if ($file->path && Storage::disk(\QalamDownloads\Models\File::DISK)->exists($file->path)) {
            return Storage::disk(\QalamDownloads\Models\File::DISK)->download($file->path, $file->original_name ?: basename($file->path), ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);
        }

        abort_unless($file->external_url && preg_match('~^https?://~i', $file->external_url), 404);

        return redirect()->away($file->external_url);
    }

    public function review(Request $request): RedirectResponse|Response
    {
        FrontendController::bootLocale();
        $order = self::order((string) $request->input('number'), $request->input('t'));
        $plugin = app(PluginManager::class)->instance('qalam-store');

        if (! $order || ! $plugin || ! (bool) $plugin->setting('reviews_enabled', true) || $order->payment_status !== 'paid' || $order->status === 'cancelled') {
            return app(FrontendController::class)->notFound();
        }

        $productId = (int) $request->input('product');
        $rating = (int) $request->input('rating');
        $body = $request->input('body');
        $back = $order->url().'#qs-reviews';

        if (! OrderItem::query()->where('order_id', $order->id)->where('product_id', $productId)->exists() || $rating < 1 || $rating > 5 || ($body !== null && ! is_string($body))) {
            return redirect()->to($order->url().'&review=invalid#qs-reviews');
        }

        try {
            Review::query()->firstOrCreate(['order_id' => $order->id, 'product_id' => $productId], [
                'name' => mb_substr(trim((string) strtok((string) $order->customer_name, ' ')) ?: (string) $order->customer_name, 0, 80),
                'rating' => $rating,
                'body' => mb_substr(trim((string) $body), 0, 2000) ?: null,
                'is_approved' => ! (bool) $plugin->setting('reviews_moderation', true),
                'locale' => app()->getLocale(),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
        }

        return redirect()->to($order->url().'&review=thanks#qs-reviews');
    }

    /** The subscription's own page, from its secret link: status, next payment, renewal orders, cancel and pay. */
    public function subscription(Request $request, int $id): Response
    {
        FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $subscription = self::subscriptionFor($id, $request->query('t'));

        if (! $subscription) {
            return app(FrontendController::class)->notFound();
        }

        app()->setLocale($subscription->locale ?: app()->getLocale());
        $request->attributes->set('qalam.sensitive', true);
        $plugin = app(PluginManager::class)->instance('qalam-store');
        $t = fn (string $key, array $replace = []) => __('qalam-store::subscriptions.'.$key, $replace);
        $open = $subscription->ended() ? null : $subscription->openRenewal();
        $done = (string) $request->query('done');
        $status = match (true) {
            $subscription->cancel_at_period_end && ! $subscription->ended() => $t('ends_on', ['date' => qalam_date($subscription->next_payment_at)]),
            default => Subscription::statusLabels()[$subscription->status] ?? $subscription->status,
        };

        $response = app(ThemeRenderer::class)->render(['@qalam-store/subscription'], [
            'subscription' => [
                'id' => $subscription->id,
                'token' => $subscription->token,
                'number' => $subscription->number(),
                'name' => $subscription->name,
                'status' => $status,
                'terms' => Terms::describe(['price' => $subscription->price, 'interval' => $subscription->interval, 'trial_days' => 0, 'signup_fee' => 0, 'renewals' => $subscription->renewals_limit]),
                'next' => ! $subscription->ended() && ! $subscription->cancel_at_period_end && $subscription->next_payment_at ? qalam_date($subscription->next_payment_at) : null,
                'renewals' => $subscription->renewals_count,
                'card' => $subscription->hasCard(),
                'can_cancel' => ! $subscription->ended() && ! $subscription->cancel_at_period_end,
                'orders' => $subscription->orders()->get()->map(fn (Order $o) => [
                    'number' => $o->number, 'date' => qalam_date($o->created_at), 'total' => Money::format((int) $o->total),
                    'payment' => Order::paymentLabels()[$o->payment_status] ?? $o->payment_status,
                    'status' => Order::statusLabels()[$o->status] ?? $o->status, 'url' => $o->url(),
                ])->all(),
                'open' => $open ? [
                    'number' => $open->number,
                    'total' => Money::format((int) $open->total),
                    'url' => $open->url(),
                    'methods' => self::methods($plugin, (string) $open->payment_method),
                ] : null,
                'done' => in_array($done, ['cancelled', 'card_removed', 'invalid', 'payment_open'], true) ? $t('done_'.$done) : null,
                'cancel_url' => route('qalam-store.subscription-cancel'),
                'card_url' => route('qalam-store.subscription-card'),
                'pay_url' => route('qalam-store.subscription-pay'),
                'base_url' => Locales::url('/'.$plugin->base()),
            ],
            'labels' => collect(['subscription', 'status', 'next_payment', 'renewals_done', 'card_saved', 'remove_card', 'remove_card_confirm', 'cancel', 'cancel_confirm', 'renewal_orders', 'pay_renewal', 'pay_now', 'payment_method', 'no_card'])
                ->mapWithKeys(fn ($k) => [$k => $t($k)])->all() + collect(['order_number', 'invoice_date', 'total', 'payment_status', 'order_status', 'continue'])
                ->mapWithKeys(fn ($k) => [$k => __('qalam-store::messages.'.$k)])->all(),
            'seo' => ['title' => $t('subscription').' '.$subscription->number(), 'noindex' => true],
        ]);
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function cancelSubscription(Request $request): RedirectResponse|Response
    {
        $subscription = self::subscriptionFor((int) $request->input('id'), $request->input('t'));

        if (! $subscription) {
            FrontendController::bootLocale();

            return app(FrontendController::class)->notFound();
        }

        return redirect()->to($subscription->url().'&done='.(Billing::cancel($subscription) ? 'cancelled' : 'invalid'));
    }

    public function removeCard(Request $request): RedirectResponse|Response
    {
        $subscription = self::subscriptionFor((int) $request->input('id'), $request->input('t'));

        if (! $subscription) {
            FrontendController::bootLocale();

            return app(FrontendController::class)->notFound();
        }

        Billing::forgetCard($subscription);

        return redirect()->to($subscription->url().'&done=card_removed');
    }

    /**
     * Pays the unpaid renewal order with the method the customer picks: a card is sent to the gateway, bank
     * transfer and cash show their instructions. While a payment already started for the order may still go
     * through, its amount and method stay as they are: the customer can only continue with the same method.
     */
    public function payRenewal(Request $request): RedirectResponse|Response
    {
        FrontendController::bootLocale();
        $subscription = self::subscriptionFor((int) $request->input('id'), $request->input('t'));
        $order = $subscription && ! $subscription->ended() ? $subscription->openRenewal() : null;
        $plugin = app(PluginManager::class)->instance('qalam-store');
        $gateway = $plugin ? Gateways::find($plugin, (string) $request->input('method')) : null;

        if (! $subscription) {
            return app(FrontendController::class)->notFound();
        }

        if (! $order || ! $gateway || ! $gateway->available()) {
            return redirect()->to($subscription->url().'&done=invalid');
        }

        if ($order->payment_method !== $gateway->id() && Billing::paymentOpen($order)) {
            return redirect()->to($subscription->url().'&done=payment_open');
        }

        if (! Billing::reprice($order, $gateway->id())) {
            return redirect()->to($subscription->url().'&done=invalid');
        }

        $order->refresh();

        if ($order->payment_status === 'paid') {
            return redirect()->to($order->url());
        }

        $subscription->forceFill(['payment_method' => $gateway->id()])->save();
        $redirect = $gateway->start($order);

        return $redirect instanceof RedirectResponse ? $redirect : redirect()->to($order->url());
    }

    /** The store's payment methods for a renewal, the order's own one picked (or the first). */
    private static function methods(\QalamStore\Plugin $plugin, string $current): array
    {
        $available = array_values(Gateways::available($plugin));
        $ids = array_map(fn ($g) => $g->id(), $available);
        $picked = in_array($current, $ids, true) ? $current : ($ids[0] ?? '');

        return array_map(fn ($g) => ['id' => $g->id(), 'label' => $g->label(), 'description' => $g->description(), 'checked' => $g->id() === $picked], $available);
    }

    private static function subscriptionFor(int $id, mixed $token): ?Subscription
    {
        $subscription = $id > 0 ? Subscription::query()->find($id) : null;

        return $subscription && is_string($token) && hash_equals((string) $subscription->token, $token) ? $subscription : null;
    }

    private static function order(string $number, mixed $token): ?Order
    {
        $order = Order::query()->where('number', $number)->first();

        return $order && is_string($token) && hash_equals((string) $order->token, $token) ? $order : null;
    }
}
