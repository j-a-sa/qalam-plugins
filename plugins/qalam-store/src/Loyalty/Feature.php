<?php

namespace QalamStore\Loyalty;

use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use QalamMemberships\Access;
use QalamMemberships\Models\Member;
use QalamStore\Models\Order;
use QalamStore\Plugin;
use QalamStore\Support\Money;

/**
 * Loyalty points and invite links for qalam-memberships members, built on Store's checkout hooks. It runs
 * only when switched on in Store's settings and Memberships is active; Store does not require Memberships.
 */
class Feature
{
    public const SOURCE = 'loyalty';

    public const COOKIE = 'qalam_loyalty_ref';

    public static function register(): void
    {
        $feature = new self;
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || ($path === '/loyalty' && self::enabled()));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $feature->notFound($request));
        Hooks::filter('qalam-store.cart.fields', fn (string $html) => self::enabled() ? $html.$feature->cartFields() : $html, 30);
        Hooks::filter('qalam-store.quote.discounts', fn (array $rows, array $context) => self::enabled() ? [...$rows, ...$feature->discounts($context)] : $rows, 30);
        Hooks::filter('qalam-store.checkout.claim', fn (array $rows, Order $order) => self::enabled() ? $feature->claim($rows, $order) : $rows, 30);
        Hooks::action('qalam-store.order_placed', fn (Order $order) => self::enabled() && $feature->placed($order));
        Hooks::action('qalam-store.order_paid', fn (Order $order) => self::enabled() && $feature->paid($order));
        Hooks::action('qalam-store.order_status', fn (Order $order, string $status) => self::enabled() && $feature->status($order, $status));
        Hooks::action('qalam-memberships.joined', fn ($member) => self::enabled() && $feature->joined($member));
    }

    public static function store(): ?Plugin
    {
        return app(PluginManager::class)->instance('qalam-store');
    }

    public static function enabled(): bool
    {
        return class_exists(Access::class) && app(PluginManager::class)->isActive('qalam-memberships') && (bool) self::store()?->setting('loyalty_enabled', false);
    }

    public function notFound($request): mixed
    {
        return $request && self::enabled() && Locales::fromRequest($request) !== null && Locales::strip($request->path()) === '/loyalty' ? app(LoyaltyController::class)->page() : null;
    }

    public function number(string $key, int $default): int
    {
        return max(0, (int) self::store()?->setting('loyalty_'.$key, $default));
    }

    /** What 100 points are worth, in halalas. */
    public function perHundred(): int
    {
        return max(0, Money::fromInput(self::store()?->setting('loyalty_point_value', 5)));
    }

    public function worth(int $points): int
    {
        return intdiv($points * $this->perHundred(), 100);
    }

    public static function member(): ?Member
    {
        $member = Access::member();

        return $member && $member->status !== 'suspended' ? $member : null;
    }

    /** The points the member may use on an order whose products come to $goods, and what they are worth. */
    public function usable(int $balance, int $goods): array
    {
        $value = $this->perHundred();

        if ($value <= 0 || $balance < max(1, $this->number('min_points', 100))) {
            return [0, 0];
        }

        $cap = intdiv($goods * min(100, $this->number('max_percent', 50)), 100);
        $points = min($balance, intdiv($cap * 100, $value));

        return $points < max(1, $this->number('min_points', 100)) ? [0, 0] : [$points, $this->worth($points)];
    }

    public function cartFields(): string
    {
        $member = self::member();

        if (! $member) {
            return '';
        }

        $points = (int) Account::query()->where('member_id', $member->id)->value('points');

        return $points >= max(1, $this->number('min_points', 100)) ? view('qalam-store::loyalty.cart', ['points' => $points, 'worth' => Money::format($this->worth($points))])->render() : '';
    }

    public function discounts(array $context): array
    {
        if (($context['extras']['loyalty_points'] ?? '') !== '1' || ! ($member = self::member())) {
            return [];
        }

        $balance = (int) Account::query()->where('member_id', $member->id)->value('points');
        [$points, $amount] = $this->usable($balance, (int) ($context['discountable'] ?? $context['subtotal']) - (int) ($context['coupon_discount'] ?? 0));

        if ($points <= 0 || $amount <= 0) {
            return [['source' => self::SOURCE, 'error' => __('qalam-store::loyalty.cannot_use', ['min' => $this->number('min_points', 100)])]];
        }

        return [['source' => self::SOURCE, 'label' => trans_choice('qalam-store::loyalty.points_line', $points, ['count' => number_format($points)]), 'amount' => $amount, 'ref' => 'member:'.$member->id.':'.$points]];
    }

    public function claim(array $rows, Order $order): array
    {
        foreach ($rows as $i => $row) {
            if (($row['source'] ?? null) !== self::SOURCE || ! preg_match('/^member:(\d+):(\d+)$/', (string) ($row['ref'] ?? ''), $m)) {
                continue;
            }

            $member = self::member();
            $points = (int) $m[2];

            if (! $member || $member->id !== (int) $m[1] || $this->worth($points) < (int) $row['amount']) {
                $rows[$i]['error'] = __('qalam-store::loyalty.changed');

                continue;
            }

            try {
                Account::move($member->id, -$points, 'redeem', $order->id, $order->number);
            } catch (\RuntimeException) {
                $rows[$i]['error'] = __('qalam-store::loyalty.changed');

                continue;
            }

            DB::table('qalam_store_loyalty_orders')->updateOrInsert(['order_id' => $order->id], ['member_id' => $member->id, 'points_used' => $points]);
            $rows[$i]['claimed'] = true;
        }

        return $rows;
    }

    public function placed(Order $order): bool
    {
        if (! ($member = self::member()) || DB::table('qalam_store_loyalty_orders')->where('order_id', $order->id)->exists()) {
            return false;
        }

        return DB::table('qalam_store_loyalty_orders')->insert(['order_id' => $order->id, 'member_id' => $member->id]);
    }

    private function link(Order $order): ?object
    {
        return DB::table('qalam_store_loyalty_orders')->where('order_id', $order->id)->first();
    }

    public function paid(Order $order): bool
    {
        $link = $this->link($order);

        if (! $link || (int) $link->points_earned > 0 || $order->status === 'cancelled') {
            return false;
        }

        $goods = (int) $order->items()->where('tax_category', 'S')->sum('total');
        $points = intdiv(max(0, $goods - (int) $order->discount) * $this->number('earn_rate', 1), 100);

        DB::transaction(function () use ($order, $link, $points) {
            if ($points > 0) {
                Account::move((int) $link->member_id, $points, 'earn', $order->id, $order->number);
                DB::table('qalam_store_loyalty_orders')->where('order_id', $order->id)->update(['points_earned' => $points, 'earned_reversed_at' => null]);
            }

            $this->reward((int) $link->member_id, $order);
        });

        return true;
    }

    private function reward(int $memberId, Order $order): void
    {
        $account = Account::query()->where('member_id', $memberId)->lockForUpdate()->first();

        if (! $account || ! $account->referred_by || $account->referral_rewarded_at !== null) {
            return;
        }

        $account->forceFill(['referral_rewarded_at' => now()])->save();
        Account::move($memberId, $this->number('referee_points', 100), 'referral', $order->id, __('qalam-store::loyalty.note_joined'));
        Account::move((int) $account->referred_by, $this->number('referrer_points', 200), 'referral', $order->id, __('qalam-store::loyalty.note_invited', ['name' => mb_substr((string) Member::query()->whereKey($memberId)->value('name'), 0, 60)]));
    }

    private function unreward(int $memberId, Order $order): void
    {
        $account = Account::query()->where('member_id', $memberId)->lockForUpdate()->first();

        if (! $account || ! $account->referred_by || $account->referral_rewarded_at === null) {
            return;
        }

        $entries = Entry::query()->where('type', 'referral')->where('order_id', $order->id)
            ->whereIn('member_id', [$memberId, (int) $account->referred_by])->orderByDesc('id')->get()->unique('member_id');

        if (! $entries->firstWhere('member_id', $memberId)) {
            return;
        }

        foreach ($entries as $entry) {
            Account::move((int) $entry->member_id, -(int) $entry->points, 'reverse', $order->id, $entry->note, partial: true);
        }

        $account->forceFill(['referral_rewarded_at' => null])->save();
    }

    public function status(Order $order, string $status): void
    {
        $link = $this->link($order);

        if (! $link) {
            return;
        }

        if ($status === 'cancelled') {
            DB::transaction(function () use ($order, $link) {
                if ((int) $link->points_used > 0 && $link->used_returned_at === null) {
                    Account::move((int) $link->member_id, (int) $link->points_used, 'refund', $order->id, $order->number);
                    DB::table('qalam_store_loyalty_orders')->where('order_id', $order->id)->update(['used_returned_at' => now()]);
                }

                if ((int) $link->points_earned > 0 && $link->earned_reversed_at === null) {
                    Account::move((int) $link->member_id, -(int) $link->points_earned, 'reverse', $order->id, $order->number, partial: true);
                    DB::table('qalam_store_loyalty_orders')->where('order_id', $order->id)->update(['earned_reversed_at' => now(), 'points_earned' => 0]);
                }

                $this->unreward((int) $link->member_id, $order);
            });

            return;
        }

        if ((string) $order->getOriginal('status') !== 'cancelled') {
            return;
        }

        if ((int) $link->points_used > 0 && $link->used_returned_at !== null) {
            $taken = DB::transaction(function () use ($order, $link) {
                $entry = Account::move((int) $link->member_id, -(int) $link->points_used, 'redeem', $order->id, $order->number, partial: true);
                DB::table('qalam_store_loyalty_orders')->where('order_id', $order->id)->update(['used_returned_at' => null]);

                return $entry ? -$entry->points : 0;
            });

            if ($taken < (int) $link->points_used) {
                $order->forceFill(['admin_notes' => trim(trim((string) $order->admin_notes)."\n".__('qalam-store::loyalty.note_short', ['count' => (int) $link->points_used - $taken]))])->saveQuietly();
            }
        }

        if ($order->payment_status === 'paid') {
            $this->paid($order);
        }
    }

    public function joined(Member $member): void
    {
        $code = strtoupper((string) request()->cookie(self::COOKIE));
        $account = Account::for($member->id);

        if (! preg_match('/^[A-Z0-9]{8}$/', $code) || $account->referred_by) {
            return;
        }

        $referrer = Account::query()->where('referral_code', $code)->first();

        if ($referrer && $referrer->member_id !== $member->id) {
            $account->forceFill(['referred_by' => $referrer->member_id])->save();
        }
    }
}
