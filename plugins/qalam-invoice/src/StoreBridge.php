<?php

namespace QalamInvoice;

use App\Plugins\Hooks;
use QalamInvoice\Document\Qr;
use QalamInvoice\Models\Invoice;
use Throwable;

final class StoreBridge
{
    private static ?int $booted = null;

    public static function boot(): void
    {
        $dispatcher = \Illuminate\Database\Eloquent\Model::getEventDispatcher();

        if (! $dispatcher || ! class_exists(\QalamStore\Models\Order::class) || self::$booted === spl_object_id($dispatcher)) {
            return;
        }

        self::$booted = spl_object_id($dispatcher);

        \QalamStore\Models\Order::saved(function ($order) {
            try {
                self::sync($order);
            } catch (Throwable $e) {
                report($e);
            }
        });

        Hooks::filter('qalam-store.order.invoice', fn ($value, $order = null) => $order ? (self::view($order) ?? $value) : $value);
    }

    public static function enabled(): bool
    {
        return (bool) Config::get()['store_invoices'];
    }

    public static function sync(object $order): void
    {
        if (! self::enabled()) {
            return;
        }

        $changed = $order->wasRecentlyCreated || $order->wasChanged('payment_status');

        if ($changed && $order->payment_status === 'paid') {
            self::invoice($order);
        }

        if ($changed && $order->payment_status === 'refunded') {
            self::refund($order);
        }
    }

    public static function invoice(object $order): ?Invoice
    {
        return \Illuminate\Support\Facades\Cache::lock('qalam-invoice:store-order:'.$order->id, 60)->block(30, fn () => self::invoiceLocked($order));
    }

    private static function invoiceLocked(object $order): ?Invoice
    {
        $existing = Invoice::query()->where('store_order_id', $order->id)->where('kind', 'invoice')->first();

        if ($existing) {
            return $existing;
        }

        $address = (array) $order->address;
        $taxed = (float) $order->vat_rate > 0;
        $invoice = Invoice::query()->create([
            'kind' => 'invoice',
            'scope' => 'simplified',
            'store_order_id' => $order->id,
            'reference' => self::fit($order->number, 60),
            'customer_name' => self::fit($order->customer_name, 200),
            'customer_phone' => self::fit($order->phone, 25),
            'customer_email' => self::fit($order->email, 160),
            'customer_street' => self::fit($address['street'] ?? null, 120),
            'customer_building' => self::fit($address['building'] ?? null, 10),
            'customer_district' => self::fit($address['district'] ?? null, 120),
            'customer_city' => self::fit($address['city'] ?? null, 80),
            'customer_postal' => self::fit($address['postal_code'] ?? null, 10),
            'payment_means' => match ($order->payment_method) {
                'bank' => '42',
                'cod' => '10',
                default => '1',
            },
            'vat_rate' => $taxed ? (float) $order->vat_rate : 0,
            'prices_include_vat' => (bool) $order->prices_include_vat,
        ]);

        $lines = [];

        foreach ($order->items()->get() as $item) {
            $line = ['name_ar' => $item->name, 'sku' => $item->sku, 'quantity' => (int) $item->quantity, 'unit_price' => self::decimal((int) $item->unit_price)]
                + ((string) ($item->tax_category ?? 'S') === 'O' ? ['tax_category' => 'O', 'exemption_code' => 'VATEX-SA-OOS'] : []);

            if ((int) ($item->discount ?? 0) > 0 && (int) $item->total > 0) {
                $line['discount_percent'] = round(((int) $item->discount) * 100 / (int) $item->total, 2);
            }

            $lines[] = $line;
        }

        if ((int) $order->shipping > 0) {
            $lines[] = ['name_ar' => 'الشحن', 'name_en' => 'Shipping', 'quantity' => 1, 'unit_price' => self::decimal((int) $order->shipping)];
        }

        if ((int) $order->fees > 0) {
            $lines[] = ['name_ar' => 'رسوم الدفع عند الاستلام', 'name_en' => 'Cash on delivery fee', 'quantity' => 1, 'unit_price' => self::decimal((int) $order->fees)];
        }

        foreach ($lines as $n => $line) {
            $invoice->items()->create($line + ['tax_category' => 'S', 'sort' => $n]);
        }

        $invoice->recalculate();

        if ($taxed === (Config::mode() === 'nontax')) {
            self::hold($invoice, 'err_store_vat');

            return $invoice->fresh();
        }

        $difference = (int) $order->total - (int) $invoice->total;

        // A coupon becomes a discount percentage with two decimals on each line: at most 0.005% of the
        // products' total can be lost to that rounding, on top of a halala per line.
        $tolerance = count($lines) + ((int) ($order->discount ?? 0) > 0 ? (int) ceil(((int) $order->subtotal) * 0.00005) : 0);

        if ($difference !== 0 && abs($difference) > $tolerance) {
            self::hold($invoice, 'err_store_total');

            return $invoice->fresh();
        }

        // The amount due is what the customer paid for the order, whatever the line rounding came to.
        if ((int) $invoice->rounding !== $difference) {
            $invoice->forceFill(['rounding' => $difference])->saveQuietly();
        }

        return self::issue($invoice);
    }

    public static function refund(object $order): ?Invoice
    {
        $original = Invoice::query()->where('store_order_id', $order->id)->where('kind', 'invoice')->where('status', 'issued')->first();

        if (! $original || Invoice::query()->where('original_id', $original->id)->where('kind', 'credit')->where('status', 'issued')->exists()) {
            return null;
        }

        $note = $original->adjustment('credit');
        $note->forceFill([
            'reason' => 'استرجاع الطلب / Order refunded '.$order->number,
            'store_order_id' => $order->id,
            'reference' => $order->number,
            'rounding' => (int) $original->rounding,
        ])->save();

        return self::issue($note);
    }

    public static function view(object $order): ?array
    {
        $invoice = Invoice::query()->where('store_order_id', $order->id)->where('kind', 'invoice')->where('status', 'issued')->first();

        if (! $invoice || ! Mailer::shareable($invoice) || blank($invoice->public_token)) {
            return null;
        }

        return [
            'number' => $invoice->number,
            'url' => route('qalam-invoice.public', ['token' => $invoice->public_token]),
            'qr' => $invoice->isTax() && filled($invoice->qr) ? Qr::svg((string) $invoice->qr, 180) : null,
        ];
    }

    private static function issue(Invoice $invoice): Invoice
    {
        try {
            $issued = Issuer::issue($invoice, false);
        } catch (IssueException $e) {
            self::hold($invoice, ...$e->errors);

            return $invoice->fresh();
        } catch (Throwable $e) {
            report($e);
            self::hold($invoice, 'err_store_failed');

            return $invoice->fresh();
        }

        if ($issued->mode === 'phase2') {
            app()->terminating(function () use ($issued) {
                $fresh = $issued->fresh();

                if ($fresh) {
                    Submitter::submit($fresh);
                }
            });
        }

        return $issued;
    }

    private static function hold(Invoice $invoice, string ...$errors): void
    {
        $messages = (new IssueException($errors))->messages();
        $invoice->forceFill(['zatca_messages' => array_map(fn (string $m) => ['type' => 'ERROR', 'code' => '', 'message' => $m], $messages)])->saveQuietly();
    }

    private static function fit(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function decimal(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
    }
}
