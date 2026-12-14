<?php

namespace QalamGiftcards;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use QalamGiftcards\Filament\Resources\Cards\CardResource;
use QalamGiftcards\Models\Card;
use QalamStore\Models\Order;
use QalamStore\Support\Money;
use Throwable;

class Plugin extends BasePlugin
{
    public const SOURCE = 'qalam-giftcards';

    public function register(): void
    {
        Hooks::filter('qalam-store.cart.fields', fn (string $html, string $locale = '') => $html.$this->cartFields(), 20);
        Hooks::filter('qalam-store.quote.tenders', fn (array $rows, array $context) => [...$rows, ...$this->tenders($context)], 20);
        Hooks::filter('qalam-store.checkout.claim', fn (array $rows, Order $order) => $this->claim($rows, $order), 20);
        Hooks::action('qalam-store.order_placed', fn (Order $order) => $this->placed($order));
        Hooks::action('qalam-store.order_paid', fn (Order $order) => $this->paid($order));
        Hooks::action('qalam-store.order_status', fn (Order $order, string $status) => $this->status($order, $status));
    }

    public function adminResources(): array
    {
        return [CardResource::class];
    }

    public static function giftProducts(): array
    {
        return DB::table('qalam_giftcards_products')->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function member(): mixed
    {
        if (! class_exists(\QalamMemberships\Access::class) || ! (bool) app(\App\Plugins\PluginManager::class)->instance(self::SOURCE)?->setting('allow_credit_login', true)) {
            return null;
        }

        $member = \QalamMemberships\Access::member();

        return $member && $member->email_verified_at !== null ? $member : null;
    }

    private function cartFields(): string
    {
        $member = self::member();
        $credit = $member ? Card::creditFor($member->email) : null;

        return view('qalam-giftcards::cart', [
            'credit' => $credit && $credit->problem() === null ? Money::format($credit->balance) : null,
            'gifts' => self::giftProducts() !== [],
        ])->render();
    }

    private function error(string $key): array
    {
        return ['source' => self::SOURCE, 'error' => __('qalam-giftcards::messages.'.$key)];
    }

    private function tenders(array $context): array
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
            $key = 'qalam-giftcards:'.sha1((string) request()->ip());

            if (RateLimiter::tooManyAttempts($key, 10)) {
                return [$this->error('too_many')];
            }

            $card = Card::lookup($code);

            if (! $card) {
                RateLimiter::hit($key, 600);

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

    private function row(Card $card): array
    {
        return [
            'source' => self::SOURCE,
            'label' => __($card->kind === 'credit' ? 'qalam-giftcards::messages.credit_line' : 'qalam-giftcards::messages.card_line', ['card' => $card->masked()]),
            'amount' => $card->balance,
            'ref' => 'card:'.$card->id,
        ];
    }

    private function claim(array $rows, Order $order): array
    {
        foreach ($rows as $i => $row) {
            if (($row['source'] ?? null) !== self::SOURCE || ! preg_match('/^card:(\d+)$/', (string) ($row['ref'] ?? ''), $m)) {
                continue;
            }

            $card = Card::query()->whereKey((int) $m[1])->lockForUpdate()->first();

            if (! $card || $card->problem() !== null || $card->balance < (int) $row['amount']) {
                $rows[$i]['error'] = __('qalam-giftcards::messages.changed');

                continue;
            }

            Card::move($card->id, -(int) $row['amount'], 'redeem', $order->id, $order->number);
            $rows[$i]['claimed'] = true;
        }

        return $rows;
    }

    private function placed(Order $order): void
    {
        $gifts = self::giftProducts();
        $items = $order->items()->whereIn('product_id', $gifts ?: [0])->get();

        if ($items->isEmpty()) {
            return;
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
    }

    private function paid(Order $order): void
    {
        $months = (int) $this->setting('expiry_months', 0);

        foreach (Card::query()->where('order_id', $order->id)->whereNull('delivered_at')->get() as $card) {
            DB::transaction(function () use ($card, $months) {
                $card->forceFill(['is_active' => true, 'delivered_at' => now(), 'expires_at' => $months > 0 ? now()->addMonths($months) : null])->save();
                Card::move($card->id, (int) $card->initial, 'issue', $card->order_id);
            });
            self::send($card->fresh(), $order->locale);
        }
    }

    private function status(Order $order, string $status): void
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
            $order->forceFill(['admin_notes' => trim(trim((string) $order->admin_notes)."\n".__('qalam-giftcards::messages.note_short', ['amount' => Money::format($short)]))])->saveQuietly();
        }
    }

    /** What each card has paid towards the order so far, after any refunds. */
    private function spentOn(Order $order): array
    {
        return DB::table('qalam_giftcards_entries')->where('order_id', $order->id)->whereIn('type', ['redeem', 'refund'])
            ->groupBy('card_id')->selectRaw('card_id, -SUM(amount) as spent')->pluck('spent', 'card_id')->map(fn ($v) => (int) $v)->all();
    }

    public static function send(Card $card, ?string $locale = null): bool
    {
        if (! filter_var($card->email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $locale = $locale ?: app()->getLocale();

        try {
            Mail::html(view('qalam-giftcards::mail', ['card' => $card, 'code' => $card->code, 'amount' => Money::format($card->balance, $locale), 'locale' => $locale, 'dir' => qalam_dir($locale), 'url' => url('/')])->render(),
                fn ($m) => $m->to($card->email)->subject(__('qalam-giftcards::messages.mail_subject', ['site' => \App\Core\Settings\SiteIdentity::title($locale)], $locale)));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
