<?php

namespace QalamStore;

use App\Core\Business\Vat;
use App\Core\Business\VatCalculator;
use App\Plugins\Hooks;
use QalamStore\Models\Coupon;
use QalamStore\Models\Product;
use QalamStore\Models\ShippingZone;
use QalamStore\Support\Money;

final class Pricing
{
    public function __construct(private Plugin $plugin) {}

    /** $live false (inside the checkout transaction) prices a carrier zone from a cached quote only, never a live call. */
    public function quote(array $items, ?string $method = null, ?string $coupon = null, ?string $city = null, bool $live = true, array $context = []): array
    {
        $context = ['extras' => self::extras($context['extras'] ?? []), 'email' => (string) ($context['email'] ?? ''), 'phone' => (string) ($context['phone'] ?? ''), 'city' => (string) $city, 'method' => (string) $method, 'checkout' => ! $live];
        $wanted = [];

        foreach ($items as $key => $quantity) {
            if (preg_match('/^(\d{1,10})(?::(\d{1,10}))?$/', (string) $key, $m) && (int) $quantity > 0) {
                $key = (int) $m[1].(($m[2] ?? '') !== '' ? ':'.(int) $m[2] : '');

                if (isset($wanted[$key]) || count($wanted) < 20) {
                    $wanted[$key] = min(99, ($wanted[$key] ?? 0) + (int) $quantity);
                }
            }
        }

        $gifts = \QalamStore\Giftcards\Feature::enabled();
        $products = Product::query()->visible()->with('variants')
            ->whereKey(array_unique(array_map(fn (string $key) => (int) explode(':', $key)[0], array_keys($wanted))))
            ->get()->keyBy('id');
        $lines = [];
        $errors = [];
        $subtotal = 0;

        foreach ($wanted as $key => $quantity) {
            [$productId, $variantId] = array_pad(explode(':', (string) $key), 2, null);
            $product = $products->get((int) $productId);
            $options = $product?->options();

            if (! $product || ($options->isEmpty() && $variantId !== null)) {
                continue;
            }

            $variant = $options->isNotEmpty() ? $options->firstWhere('id', (int) $variantId) : null;

            if ($options->isNotEmpty() && ! $variant) {
                continue;
            }

            $name = mb_substr($variant ? $product->name.' — '.$variant->name : $product->name, 0, 200);
            $stock = $variant ? $variant->stock : $product->stock;

            if ($stock !== null && $stock < $quantity) {
                $errors[] = __('qalam-store::messages.out_of_stock', ['name' => $name, 'count' => max(0, (int) $stock)]);
                $quantity = max(0, (int) $stock);

                if ($quantity === 0) {
                    continue;
                }
            }

            $unit = $variant?->price ?? $product->price;
            $total = $unit * $quantity;
            $subtotal += $total;
            $lines[] = [
                'product' => $product, 'variant' => $variant, 'key' => (string) $key, 'id' => $product->id, 'variant_id' => $variant?->id,
                'name' => $name, 'sku' => $variant?->sku ?: $product->sku, 'unit' => $unit, 'quantity' => $quantity, 'total' => $total, 'stock' => $stock,
                'tax_category' => $gifts && $product->is_gift_card ? 'O' : 'S',
            ];
        }

        [$lines, $errors] = \QalamStore\Subscriptions\Terms::shape($lines, $errors);
        $subtotal = array_sum(array_column($lines, 'total'));
        $goods = array_values(array_filter($lines, fn (array $line) => ($line['tax_category'] ?? 'S') === 'S'));
        $discountable = array_sum(array_column($goods, 'total'));
        $code = null;
        $couponError = null;
        $discount = 0;
        $freeShipping = false;

        if ($coupon !== null && trim($coupon) !== '' && $lines !== []) {
            $found = Coupon::lookup($coupon);
            $couponError = $found ? $found->problem($discountable) : 'coupon_invalid';

            if ($found && $couponError === null) {
                $code = $found->code;
                $discount = $found->discountOn($discountable);
                $freeShipping = $found->type === 'free_shipping';
            }
        }

        $couponDiscount = $discount;
        $adjustments = [];
        $notices = [];

        if ($lines !== []) {
            $offered = Hooks::applyTypedFilters('array', 'qalam-store.quote.discounts', [], $context + ['lines' => $lines, 'subtotal' => $subtotal, 'discountable' => $discountable, 'coupon_discount' => $couponDiscount]);
            [$rows, $notices] = self::rows($offered, 'discount', $discountable - $couponDiscount);
            $adjustments = $rows;
            $discount += array_sum(array_column($rows, 'amount'));
        }

        if ($discount > 0) {
            $lines = self::spread($lines, $discount, $discountable);
        }

        $zone = ShippingZone::forCity($city);
        $freeOver = $zone?->free_over ?? Money::fromInput($this->plugin->setting('free_shipping_over', 0));
        $digitalOnly = $goods !== [] && collect($goods)->every(fn (array $line) => (bool) $line['product']->download_id);
        $shipping = $goods === [] || $digitalOnly || $freeShipping || ($freeOver > 0 && $discountable - $discount >= $freeOver) ? 0
            : ($zone ? \QalamStore\Shipping\LiveRates::fee($zone, $goods, (string) $city, $zone->fee, $live) : Money::fromInput($this->plugin->setting('shipping_fee', 25)));
        $fees = $method === 'cod' && $lines !== [] ? Money::fromInput($this->plugin->setting('cod_fee', 0)) : 0;
        $gross = $subtotal - $discount + $shipping + $fees;
        $rate = Vat::rate();
        $inclusive = Vat::inclusive();
        $vat = $rate > 0 && $lines !== [] ? VatCalculator::document(self::vatLines($lines, $shipping, $fees), $rate, $inclusive)['vat'] : 0;
        $total = $inclusive ? $gross : $gross + $vat;
        $prepaid = 0;

        if ($lines !== [] && $total > 0 && ! collect($lines)->contains(fn (array $line) => isset($line['subscription']))) {
            $offered = Hooks::applyTypedFilters('array', 'qalam-store.quote.tenders', [], $context + ['lines' => $lines, 'subtotal' => $subtotal, 'total' => $total]);
            [$rows, $more] = self::rows($offered, 'tender', $total);
            $adjustments = array_merge($adjustments, $rows);
            $notices = array_merge($notices, $more);
            $prepaid = array_sum(array_column($rows, 'amount'));
        }

        return [
            'lines' => $lines,
            'errors' => $errors,
            'subtotal' => $subtotal,
            'shipping' => $shipping,
            'fees' => $fees,
            'vat' => $vat,
            'total' => $total,
            'rate' => $rate,
            'inclusive' => $inclusive,
            'free_shipping_over' => $freeOver,
            'delivery' => $zone?->delivery,
            'discount' => $discount,
            'coupon_discount' => $couponDiscount,
            'discountable' => $discountable,
            'coupon' => $code,
            'coupon_error' => $couponError,
            'adjustments' => $adjustments,
            'notices' => $notices,
            'prepaid' => $prepaid,
            'amount_due' => $total - $prepaid,
            'context' => $context,
        ];
    }

    /**
     * Extra cart fields (the qalam-store.cart.fields hook) as short strings under simple keys, the same
     * for a quote and for checkout.
     */
    public static function extras(mixed $extras): array
    {
        $clean = [];

        foreach (is_array($extras) ? $extras : [] as $key => $value) {
            if (count($clean) < 20 && is_string($key) && preg_match('/^[a-z0-9_-]{1,40}$/', $key) && (is_scalar($value) || $value === null)) {
                $clean[$key] = mb_substr(trim(strip_tags((string) $value)), 0, 500);
            }
        }

        return $clean;
    }

    /**
     * Rows a plugin offered through qalam-store.quote.discounts or qalam-store.quote.tenders: each has a
     * source (the plugin's slug), a label and an amount in halalas, and may carry a ref for the plugin's
     * own use. Together they never pass $limit; a row with an error and no amount becomes a notice.
     */
    private static function rows(array $offered, string $kind, int $limit): array
    {
        $rows = [];
        $notices = [];
        $left = max(0, $limit);

        foreach ($offered as $row) {
            if (! is_array($row) || ! is_string($row['source'] ?? null) || ! preg_match('/^[a-z0-9-]{1,60}$/', $row['source'])) {
                continue;
            }

            if (is_string($row['error'] ?? null) && trim($row['error']) !== '') {
                $notices[] = ['source' => $row['source'], 'message' => mb_substr(trim($row['error']), 0, 300)];

                continue;
            }

            $amount = min($left, max(0, (int) ($row['amount'] ?? 0)));

            if ($amount <= 0) {
                continue;
            }

            $left -= $amount;
            $rows[] = [
                'kind' => $kind,
                'source' => $row['source'],
                'label' => mb_substr(trim(strip_tags((string) ($row['label'] ?? ''))), 0, 120) ?: $row['source'],
                'amount' => $amount,
                'ref' => is_scalar($row['ref'] ?? null) ? mb_substr((string) $row['ref'], 0, 120) : null,
            ];
        }

        return [$rows, $notices];
    }

    /**
     * The order as invoice lines (a coupon becomes each line's discount percentage, shipping and the cash
     * on delivery fee are lines of their own), so the VAT here is the VAT on the invoice made from it.
     */
    public static function vatLines(array $lines, int $shipping, int $fees): array
    {
        $out = [];

        foreach ($lines as $line) {
            $row = ['quantity' => (int) $line['quantity'], 'unit_price' => Money::decimal((int) $line['unit'])]
                + (($line['tax_category'] ?? 'S') === 'O' ? ['tax_category' => 'O', 'exemption_code' => 'VATEX-SA-OOS'] : []);

            if ((int) ($line['discount'] ?? 0) > 0 && (int) $line['total'] > 0) {
                $row['discount_percent'] = round(((int) $line['discount']) * 100 / (int) $line['total'], 2);
            }

            $out[] = $row;
        }

        foreach ([$shipping, $fees] as $amount) {
            if ($amount > 0) {
                $out[] = ['quantity' => 1, 'unit_price' => Money::decimal($amount)];
            }
        }

        return $out;
    }

    /**
     * Shares a discount over the taxed lines in proportion to their totals (the last halalas go to the
     * largest line), so each order line and the invoice made from it carry their own part. Gift cards
     * take no part: a card is always worth its price.
     */
    private static function spread(array $lines, int $discount, int $subtotal): array
    {
        $given = 0;

        foreach ($lines as $i => $line) {
            $part = $subtotal > 0 && ($line['tax_category'] ?? 'S') === 'S' ? intdiv($line['total'] * $discount, $subtotal) : 0;
            $lines[$i]['discount'] = $part;
            $given += $part;
        }

        if ($lines !== [] && $given < $discount) {
            $totals = array_map(fn (array $line) => ($line['tax_category'] ?? 'S') === 'S' ? $line['total'] : -1, $lines);
            $largest = array_keys($lines)[array_search(max($totals), $totals, true)];
            $lines[$largest]['discount'] += $discount - $given;
        }

        return $lines;
    }

    public function present(array $quote, string $base): array
    {
        return [
            'lines' => array_map(fn ($l) => [
                'id' => $l['key'],
                'name' => $l['name'],
                'quantity' => $l['quantity'],
                'unit' => Money::format($l['unit']),
                'total' => Money::format($l['total']),
                'url' => url('/'.$base.'/'.rawurlencode($l['product']->slug)),
                'image' => $l['product']->imageUrl($l['product']->cover ?: ($l['product']->images[0] ?? null)),
                'max' => isset($l['subscription']) ? 1 : ($l['stock'] === null ? 99 : min(99, (int) $l['stock'])),
            ] + (isset($l['subscription']) || ! empty($l['fee']) ? [
                'fixed' => ! empty($l['fee']),
                'note' => isset($l['subscription']) ? \QalamStore\Subscriptions\Terms::describe($l['subscription']) : null,
            ] : []), $quote['lines']),
            'errors' => $quote['errors'],
            'subtotal' => Money::format($quote['subtotal']),
            'shipping' => $quote['shipping'] > 0 ? Money::format($quote['shipping']) : __('qalam-store::messages.free'),
            'delivery' => $quote['delivery'] ?? null,
            'fees' => $quote['fees'] > 0 ? Money::format($quote['fees']) : null,
            'vat' => $quote['rate'] > 0 ? Money::format($quote['vat']) : null,
            'vat_label' => $quote['rate'] > 0 ? __($quote['inclusive'] ? 'qalam-store::messages.vat_included' : 'qalam-store::messages.vat_added', ['rate' => rtrim(rtrim(number_format($quote['rate'], 2), '0'), '.')]) : null,
            'total' => Money::format($quote['total']),
            'discount' => ($quote['coupon_discount'] ?? 0) > 0 ? '− '.Money::format($quote['coupon_discount']) : null,
            'adjustments' => array_map(fn (array $row) => ['kind' => $row['kind'], 'source' => $row['source'], 'label' => $row['label'], 'amount' => '− '.Money::format($row['amount'])], $quote['adjustments'] ?? []),
            'notices' => array_column($quote['notices'] ?? [], 'message'),
            'amount_due' => ($quote['prepaid'] ?? 0) > 0 ? Money::format($quote['amount_due']) : null,
            'nothing_due' => $quote['lines'] !== [] && ($quote['prepaid'] ?? 0) > 0 && ($quote['amount_due'] ?? 1) <= 0,
            'coupon' => $quote['coupon'] ?? null,
            'coupon_error' => ($quote['coupon_error'] ?? null) ? __('qalam-store::messages.'.$quote['coupon_error']) : null,
            'free_hint' => $quote['free_shipping_over'] > 0 && $quote['shipping'] > 0 ? __('qalam-store::messages.free_hint', ['amount' => Money::format($quote['free_shipping_over'] - (($quote['discountable'] ?? $quote['subtotal']) - ($quote['discount'] ?? 0)))]) : null,
            'empty' => $quote['lines'] === [],
        ];
    }
}
