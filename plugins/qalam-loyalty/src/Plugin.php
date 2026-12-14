<?php

namespace QalamLoyalty;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use QalamLoyalty\Filament\Resources\Entries\EntryResource;
use QalamLoyalty\Http\LoyaltyController;
use QalamLoyalty\Models\Account;
use QalamMemberships\Access;
use QalamMemberships\Models\Member;
use QalamStore\Models\Order;
use QalamStore\Support\Money;

class Plugin extends BasePlugin
{
    public const SOURCE = 'qalam-loyalty';

    public const COOKIE = 'qalam_loyalty_ref';

    public function register(): void
    {
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/loyalty');
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $this->notFound($request));
        Hooks::filter('qalam-store.cart.fields', fn (string $html) => $html.$this->cartFields(), 30);
        Hooks::filter('qalam-store.quote.discounts', fn (array $rows, array $context) => [...$rows, ...$this->discounts($context)], 30);
        Hooks::filter('qalam-store.checkout.claim', fn (array $rows, Order $order) => $this->claim($rows, $order), 30);
        Hooks::action('qalam-store.order_placed', fn (Order $order) => $this->placed($order));
        Hooks::action('qalam-store.order_paid', fn (Order $order) => $this->paid($order));
        Hooks::action('qalam-store.order_status', fn (Order $order, string $status) => $this->status($order, $status));
        Hooks::action('qalam-memberships.joined', fn (Member $member) => $this->joined($member));
    }

    public function adminResources(): array
    {
        return [EntryResource::class];
    }

    private function notFound($request): mixed
    {
        return $request && Locales::fromRequest($request) !== null && Locales::strip($request->path()) === '/loyalty' ? app(LoyaltyController::class)->page() : null;
    }

    public function number(string $key, int $default): int
    {
        return max(0, (int) $this->setting($key, $default));
    }

    /** What 100 points are worth, in halalas. */
    public function perHundred(): int
    {
        return max(0, Money::fromInput($this->setting('point_value', 5)));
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

    private function cartFields(): string
    {
        $member = self::member();

        if (! $member) {
            return '';
        }

        $points = (int) Account::query()->where('member_id', $member->id)->value('points');

        return $points >= max(1, $this->number('min_points', 100)) ? view('qalam-loyalty::cart', ['points' => $points, 'worth' => Money::format($this->worth($points))])->render() : '';
    }

    private function discounts(array $context): array
    {
        if (($context['extras']['loyalty_points'] ?? '') !== '1' || ! ($member = self::member())) {
            return [];
        }

        $balance = (int) Account::query()->where('member_id', $member->id)->value('points');
        [$points, $amount] = $this->usable($balance, (int) $context['subtotal'] - (int) ($context['coupon_discount'] ?? 0));

        if ($points <= 0 || $amount <= 0) {
            return [['source' => self::SOURCE, 'error' => __('qalam-loyalty::messages.cannot_use', ['min' => $this->number('min_points', 100)])]];
        }

        return [['source' => self::SOURCE, 'label' => trans_choice('qalam-loyalty::messages.points_line', $points, ['count' => number_format($points)]), 'amount' => $amount, 'ref' => 'member:'.$member->id.':'.$points]];
    }

    private function claim(array $rows, Order $order): array
    {
        foreach ($rows as $i => $row) {
            if (($row['source'] ?? null) !== self::SOURCE || ! preg_match('/^member:(\d+):(\d+)$/', (string) ($row['ref'] ?? ''), $m)) {
                continue;
            }

            $member = self::member();
            $points = (int) $m[2];

            if (! $member || $member->id !== (int) $m[1] || $this->worth($points) < (int) $row['amount']) {
                $rows[$i]['error'] = __('qalam-loyalty::messages.changed');

                continue;
            }

            try {
                Account::move($member->id, -$points, 'redeem', $order->id, $order->number);
            } catch (\RuntimeException) {
                $rows[$i]['error'] = __('qalam-loyalty::messages.changed');

                continue;
            }

            DB::table('qalam_loyalty_orders')->updateOrInsert(['order_id' => $order->id], ['member_id' => $member->id, 'points_used' => $points]);
            $rows[$i]['claimed'] = true;
        }

        return $rows;
    }

    private function placed(Order $order): void
    {
        if (($member = self::member()) && ! DB::table('qalam_loyalty_orders')->where('order_id', $order->id)->exists()) {
            DB::table('qalam_loyalty_orders')->insert(['order_id' => $order->id, 'member_id' => $member->id]);
        }
    }

    private function link(Order $order): ?object
    {
        return DB::table('qalam_loyalty_orders')->where('order_id', $order->id)->first();
    }

    private function paid(Order $order): void
    {
        $link = $this->link($order);

        if (! $link || (int) $link->points_earned > 0 || $order->status === 'cancelled') {
            return;
        }

        $points = intdiv(max(0, (int) $order->subtotal - (int) $order->discount) * $this->number('earn_rate', 1), 100);

        DB::transaction(function () use ($order, $link, $points) {
            if ($points > 0) {
                Account::move((int) $link->member_id, $points, 'earn', $order->id, $order->number);
                DB::table('qalam_loyalty_orders')->where('order_id', $order->id)->update(['points_earned' => $points, 'earned_reversed_at' => null]);
            }

            $this->reward((int) $link->member_id, $order);
        });
    }

    private function reward(int $memberId, Order $order): void
    {
        $account = Account::query()->where('member_id', $memberId)->lockForUpdate()->first();

        if (! $account || ! $account->referred_by || $account->referral_rewarded_at !== null) {
            return;
        }

        $account->forceFill(['referral_rewarded_at' => now()])->save();
        Account::move($memberId, $this->number('referee_points', 100), 'referral', $order->id, __('qalam-loyalty::messages.note_joined'));
        Account::move((int) $account->referred_by, $this->number('referrer_points', 200), 'referral', null, __('qalam-loyalty::messages.note_invited', ['name' => mb_substr((string) Member::query()->whereKey($memberId)->value('name'), 0, 60)]));
    }

    private function status(Order $order, string $status): void
    {
        $link = $this->link($order);

        if (! $link) {
            return;
        }

        if ($status === 'cancelled') {
            DB::transaction(function () use ($order, $link) {
                if ((int) $link->points_used > 0 && $link->used_returned_at === null) {
                    Account::move((int) $link->member_id, (int) $link->points_used, 'refund', $order->id, $order->number);
                    DB::table('qalam_loyalty_orders')->where('order_id', $order->id)->update(['used_returned_at' => now()]);
                }

                if ((int) $link->points_earned > 0 && $link->earned_reversed_at === null) {
                    Account::move((int) $link->member_id, -(int) $link->points_earned, 'reverse', $order->id, $order->number, partial: true);
                    DB::table('qalam_loyalty_orders')->where('order_id', $order->id)->update(['earned_reversed_at' => now(), 'points_earned' => 0]);
                }
            });

            return;
        }

        if ((string) $order->getOriginal('status') !== 'cancelled') {
            return;
        }

        if ((int) $link->points_used > 0 && $link->used_returned_at !== null) {
            $taken = DB::transaction(function () use ($order, $link) {
                $entry = Account::move((int) $link->member_id, -(int) $link->points_used, 'redeem', $order->id, $order->number, partial: true);
                DB::table('qalam_loyalty_orders')->where('order_id', $order->id)->update(['used_returned_at' => null]);

                return $entry ? -$entry->points : 0;
            });

            if ($taken < (int) $link->points_used) {
                $order->forceFill(['admin_notes' => trim(trim((string) $order->admin_notes)."\n".__('qalam-loyalty::messages.note_short', ['count' => (int) $link->points_used - $taken]))])->saveQuietly();
            }
        }

        if ($order->payment_status === 'paid') {
            $this->paid($order);
        }
    }

    private function joined(Member $member): void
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
