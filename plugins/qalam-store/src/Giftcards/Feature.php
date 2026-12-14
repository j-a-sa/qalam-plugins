<?php

namespace QalamStore\Giftcards;

use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Plugin;
use QalamStore\Support\Money;
use Throwable;

/**
 * Gift cards and store credit, built on Store's own checkout hooks and switched on in Store's settings.
 * Products flagged as gift cards are sold without VAT or shipping; spending a card is a payment, so the
 * goods bought with it are taxed as usual.
 */
class Feature
{
    public const SOURCE = 'gift-cards';

    public const ATTEMPTS = 10;

    public const DECAY = 600;

    public static function register(): void
    {
        $feature = new self;
        Hooks::filter('qalam-store.cart.fields', fn (string $html, string $locale = '') => self::enabled() ? $html.$feature->cartFields() : $html, 20);
        Hooks::filter('qalam-store.quote.tenders', fn (array $rows, array $context) => self::enabled() ? [...$rows, ...$feature->tenders($context)] : $rows, 20);
        Hooks::filter('qalam-store.renewal.tenders', fn (array $rows, $subscription = null) => self::enabled() && $subscription ? [...$rows, ...$feature->renewalTenders($subscription)] : $rows, 20);
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || ($path === '/gift-cards/balance' && self::enabled()));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $feature->notFound($request));
        Hooks::filter('qalam-store.checkout.claim', fn (array $rows, Order $order) => $feature->claim($rows, $order), 20);
        Hooks::filter('qalam-store.checkout.release', fn (array $rows, Order $order) => $feature->release($rows, $order), 20);
        Hooks::action('qalam-store.order_placed', fn (Order $order) => self::enabled() && $feature->placed($order));
        Hooks::action('qalam-store.order_paid', fn (Order $order) => $feature->paid($order));
        Hooks::action('qalam-store.order_status', fn (Order $order, string $status) => $feature->status($order, $status));
    }

    public static function store(): ?Plugin
    {
        return app(PluginManager::class)->instance('qalam-store');
    }

    public static function enabled(): bool
    {
        return (bool) self::store()?->setting('giftcards_enabled', false);
    }

    public static function limiterKey(): string
    {
        return 'qalam-store-gift-cards:'.sha1((string) request()->ip());
    }

    public function notFound($request): mixed
    {
        return $request && self::enabled() && Locales::fromRequest($request) !== null && Locales::strip($request->path()) === '/gift-cards/balance'
            ? app(BalanceController::class)->page($request) : null;
    }

    public static function giftProducts(): array
    {
        return self::enabled() ? Product::query()->where('is_gift_card', true)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }

    public static function member(): mixed
    {
        if (! class_exists(\QalamMemberships\Access::class) || ! app(PluginManager::class)->isActive('qalam-memberships') || ! (bool) self::store()?->setting('giftcards_credit_login', true)) {
            return null;
        }

        $member = \QalamMemberships\Access::member();

        return $member && $member->email_verified_at !== null ? $member : null;
    }

    public function cartFields(): string
    {
        $member = self::member();
        $credit = $member ? Card::creditFor($member->email) : null;

        return view('qalam-store::giftcards.cart', [
            'credit' => $credit && $credit->problem() === null ? Money::format($credit->balance) : null,
            'gifts' => self::giftProducts() !== [],
        ])->render();
    }

    private function error(string $key): array
    {
        return ['source' => self::SOURCE, 'error' => __('qalam-store::giftcards.'.$key)];
    }

    public function tenders(array $context): array
    {
        $extras = $context['extras'] ?? [];
        $code = trim((string) ($extras['giftcard'] ?? ''));
        $useCredit = ($extras['giftcard_credit'] ?? '') === '1';
        $gifts = self::giftProducts();
        $buysGift = collect($context['lines'] ?? [])->contains(fn (array $line) => in_array((int) $line['id'], $gifts, true));
        $to = trim((string) ($extras['gift_to_email'] ?? ''));

        if ($buysGift && $to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return [$this->error('invalid_recipient')];
        }

        if ($code === '' && ! $useCredit) {
            return [];
        }

        if ($buysGift) {
            return [$this->error('not_for_gifts')];
        }

        $rows = [];

        if ($code !== '') {
            $key = self::limiterKey();

            if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
                return [$this->error('too_many')];
            }

            $card = Card::lookup($code);

            if (! $card) {
                RateLimiter::hit($key, self::DECAY);

                return [$this->error('invalid')];
            }

            if ($problem = $card->problem()) {
                return [$this->error($problem)];
            }

            $rows[$card->id] = $this->row($card);
        }

        if ($useCredit && ($member = self::member()) && ($credit = Card::creditFor($member->email)) && $credit->problem() === null) {
            $rows[$credit->id] = $this->row($credit);
        }

        return array_values($rows);
    }

    /**
     * Store credit for a renewal, only when the customer paid the subscription's first order partly with
     * their store credit: the same credit pays what it can of each renewal before any saved card is charged.
     */
    public function renewalTenders(object $subscription): array
    {
        $first = Order::query()->find($subscription->original_order_id);

        foreach ($first ? $first->adjustmentRows('tender') : [] as $row) {
            if (($row['source'] ?? null) === self::SOURCE && preg_match('/^card:(\d+)$/', (string) ($row['ref'] ?? ''), $m)) {
                $credit = Card::query()->whereKey((int) $m[1])->where('kind', 'credit')->first();

                if ($credit && $credit->problem() === null) {
                    return [$this->row($credit)];
                }
            }
        }

        return [];
    }

    private function row(Card $card): array
    {
        return [
            'source' => self::SOURCE,
            'label' => __($card->kind === 'credit' ? 'qalam-store::giftcards.credit_line' : 'qalam-store::giftcards.card_line', ['card' => $card->masked()]),
            'amount' => $card->balance,
            'ref' => 'card:'.$card->id,
        ];
    }

    public function claim(array $rows, Order $order): array
    {
        foreach ($rows as $i => $row) {
            if (($row['source'] ?? null) !== self::SOURCE || ! preg_match('/^card:(\d+)$/', (string) ($row['ref'] ?? ''), $m)) {
                continue;
            }

            $card = Card::query()->whereKey((int) $m[1])->lockForUpdate()->first();

            if (! $card || $card->problem() !== null || $card->balance < (int) $row['amount']) {
                $rows[$i]['error'] = __('qalam-store::giftcards.changed');

                continue;
            }

            Card::move($card->id, -(int) $row['amount'], 'redeem', $order->id, $order->number);
            $rows[$i]['claimed'] = true;
        }

        return $rows;
    }

    /** Gives back to each card the part of what it paid that the order no longer needs. */
    public function release(array $rows, Order $order): array
    {
        foreach ($rows as $i => $row) {
            if (($row['source'] ?? null) !== self::SOURCE || ! preg_match('/^card:(\d+)$/', (string) ($row['ref'] ?? ''), $m) || (int) ($row['amount'] ?? 0) <= 0) {
                continue;
            }

            Card::move((int) $m[1], (int) $row['amount'], 'refund', $order->id, $order->number);
            $rows[$i]['released'] = true;
        }

        return $rows;
    }

    public function placed(Order $order): bool
    {
        $items = $order->items()->where('tax_category', 'O')->get();

        if ($items->isEmpty()) {
            return false;
        }

        $extras = \QalamStore\Pricing::extras(request()->input('extras', []));
        $to = filter_var($extras['gift_to_email'] ?? '', FILTER_VALIDATE_EMAIL) ? mb_strtolower($extras['gift_to_email']) : $order->email;

        foreach ($items as $item) {
            for ($n = 0; $n < (int) $item->quantity; $n++) {
                Card::issue([
                    'kind' => 'gift', 'email' => $to, 'recipient_name' => mb_substr($extras['gift_to_name'] ?? '', 0, 120) ?: null,
                    'sender_name' => mb_substr((string) $order->customer_name, 0, 120), 'message' => mb_substr($extras['gift_message'] ?? '', 0, 500) ?: null,
                    'initial' => (int) $item->unit_price, 'order_id' => $order->id, 'order_item_id' => $item->id, 'is_active' => false,
                ]);
            }
        }

        return true;
    }

    public function paid(Order $order): void
    {
        $months = (int) self::store()?->setting('giftcards_expiry_months', 0);

        foreach (Card::query()->where('order_id', $order->id)->whereNull('delivered_at')->get() as $card) {
            DB::transaction(function () use ($card, $months) {
                $card->forceFill(['is_active' => true, 'delivered_at' => now(), 'expires_at' => $months > 0 ? now()->addMonths($months) : null])->save();
                Card::move($card->id, (int) $card->initial, 'issue', $card->order_id);
            });
            self::send($card->fresh(), $order->locale);
        }
    }

    public function status(Order $order, string $status): void
    {
        $was = (string) $order->getOriginal('status');

        if ($status === 'cancelled') {
            DB::transaction(function () use ($order) {
                foreach ($this->spentOn($order) as $cardId => $spent) {
                    if ($spent > 0) {
                        Card::move($cardId, $spent, 'refund', $order->id, $order->number);
                    }
                }

                foreach (Card::query()->where('order_id', $order->id)->whereNotNull('delivered_at')->where('is_active', true)->get() as $card) {
                    $card->forceFill(['is_active' => false])->save();
                    $card->entries()->create(['order_id' => $order->id, 'type' => 'void', 'amount' => 0, 'balance_after' => $card->balance, 'note' => $order->number]);
                }
            });

            return;
        }

        if ($was !== 'cancelled') {
            return;
        }

        $short = 0;

        DB::transaction(function () use ($order, &$short) {
            foreach ($order->adjustmentRows('tender') as $row) {
                if (($row['source'] ?? null) !== self::SOURCE || ! preg_match('/^card:(\d+)$/', (string) ($row['ref'] ?? ''), $m)) {
                    continue;
                }

                $owed = (int) $row['amount'] - ($this->spentOn($order)[(int) $m[1]] ?? 0);
                $card = Card::query()->whereKey((int) $m[1])->lockForUpdate()->first();
                $take = $card ? min($owed, $card->balance) : 0;

                if ($take > 0) {
                    Card::move($card->id, -$take, 'redeem', $order->id, $order->number);
                }

                $short += max(0, $owed - $take);
            }

            Card::query()->where('order_id', $order->id)->whereNotNull('delivered_at')->where('is_active', false)->update(['is_active' => true]);
        });

        if ($short > 0) {
            $order->forceFill(['admin_notes' => trim(trim((string) $order->admin_notes)."\n".__('qalam-store::giftcards.note_short', ['amount' => Money::format($short)]))])->saveQuietly();
        }
    }

    /** What each card has paid towards the order so far, after any refunds. */
    private function spentOn(Order $order): array
    {
        return DB::table('qalam_store_giftcard_entries')->where('order_id', $order->id)->whereIn('type', ['redeem', 'refund'])
            ->groupBy('card_id')->selectRaw('card_id, -SUM(amount) as spent')->pluck('spent', 'card_id')->map(fn ($v) => (int) $v)->all();
    }

    public static function send(Card $card, ?string $locale = null): bool
    {
        if (! filter_var($card->email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $locale = $locale ?: app()->getLocale();

        try {
            Mail::html(view('qalam-store::giftcards.mail', ['card' => $card, 'code' => $card->code, 'amount' => Money::format($card->balance, $locale), 'locale' => $locale, 'dir' => qalam_dir($locale), 'url' => url('/')])->render(),
                fn ($m) => $m->to($card->email)->subject(__('qalam-store::giftcards.mail_subject', ['site' => \App\Core\Settings\SiteIdentity::title($locale)], $locale)));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
