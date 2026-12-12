<?php

namespace QalamStore\Subscriptions;

use QalamStore\Models\Product;
use QalamStore\Models\Variant;
use QalamStore\Support\Money;

/**
 * The cart rule for subscriptions: a subscription is bought on its own, one at a time. Its first
 * order charges the first period (nothing during a free trial) plus the signup fee as its own line.
 */
final class Terms
{
    /** The terms a subscription line is sold on, saved on the order so later product edits do not change them. */
    public static function of(Product $product, ?Variant $variant): array
    {
        return [
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'name' => mb_substr($variant ? $product->name.' — '.$variant->name : $product->name, 0, 200),
            'sku' => $variant?->sku ?: $product->sku,
            'price' => (int) ($variant?->price ?? $product->price),
            'interval' => (string) $product->subscription_interval,
            'renewals' => $product->subscription_renewals !== null && (int) $product->subscription_renewals > 0 ? (int) $product->subscription_renewals : null,
            'signup_fee' => max(0, (int) $product->subscription_signup_fee),
            'trial_days' => max(0, (int) $product->subscription_trial_days),
        ];
    }

    /** Applies the cart rule to quote lines; returns the lines (with the signup fee line) and the errors. */
    public static function shape(array $lines, array $errors): array
    {
        $subscriptions = array_filter($lines, fn (array $line) => $line['product']->isSubscription());

        if ($subscriptions === []) {
            return [$lines, $errors];
        }

        if (count($lines) > 1) {
            $errors[] = __('qalam-store::subscriptions.cart_alone');
        }

        $out = [];

        foreach ($lines as $line) {
            if (! $line['product']->isSubscription()) {
                $out[] = $line;

                continue;
            }

            $terms = self::of($line['product'], $line['variant']);
            $unit = $terms['trial_days'] > 0 ? 0 : $terms['price'];
            $out[] = array_merge($line, [
                'quantity' => 1,
                'unit' => $unit,
                'total' => $unit,
                'subscription' => $terms,
                'name' => mb_substr($line['name'].($terms['trial_days'] > 0 ? ' — '.__('qalam-store::subscriptions.trial_line', ['days' => $terms['trial_days']]) : ''), 0, 200),
            ]);

            if ($terms['signup_fee'] > 0) {
                $out[] = [
                    'product' => $line['product'], 'variant' => null, 'key' => 'fee:'.$line['product']->id, 'id' => null, 'variant_id' => null,
                    'name' => mb_substr(__('qalam-store::subscriptions.signup_fee_line', ['name' => $terms['name']]), 0, 200),
                    'sku' => null, 'unit' => $terms['signup_fee'], 'quantity' => 1, 'total' => $terms['signup_fee'], 'stock' => null, 'fee' => true,
                ];
            }
        }

        return [$out, $errors];
    }

    /** One line for the cart and product page: "SAR 100 per month · 14-day free trial · signup fee SAR 50". */
    public static function describe(array $terms, ?string $locale = null, bool $price = true): string
    {
        $parts = $price ? [Money::format($terms['price'], $locale).' '.Interval::per($terms['interval'], $locale)] : [];

        if ($terms['trial_days'] > 0) {
            $parts[] = __('qalam-store::subscriptions.trial', ['days' => $terms['trial_days']], $locale);
        }

        if ($terms['signup_fee'] > 0) {
            $parts[] = __('qalam-store::subscriptions.signup_fee_short', ['amount' => Money::format($terms['signup_fee'], $locale)], $locale);
        }

        $parts[] = $terms['renewals'] !== null
            ? __('qalam-store::subscriptions.renews_times', ['count' => $terms['renewals']], $locale)
            : __('qalam-store::subscriptions.renews_until_cancelled', [], $locale);

        return implode(' · ', $parts);
    }
}
