<?php

namespace QalamInvoice;

use QalamInvoice\Models\Egs;
use QalamInvoice\Models\Invoice;
use QalamInvoice\Models\InvoiceItem;
use QalamInvoice\Support\Seller;
use App\Core\Documents\Text;
use QalamInvoice\Zatca\Codes;

final class Validator
{
    public static function errors(Invoice $invoice, string $mode, array $seller): array
    {
        $e = [];
        $items = $invoice->items()->get();
        $tax = $mode !== 'nontax';
        $name = Seller::legalName($seller);

        $missing = Seller::missing($mode, $seller);

        if ($missing !== []) {
            $e[] = 'err_business:'.implode(',', $missing);
        }

        if (strlen($name) > 255) {
            $e[] = 'err_seller_name_long';
        }

        if ($items->isEmpty() || $items->sum(fn (InvoiceItem $i) => (float) $i->quantity) <= 0) {
            $e[] = 'err_no_items';
        }

        foreach ($items as $item) {
            if ($item->label() === '') {
                $e[] = 'err_item_name';
                break;
            }
        }

        if ($invoice->kind !== 'invoice') {
            if (blank($invoice->reason)) {
                $e[] = 'err_reason';
            }

            if (blank($invoice->original_number) && blank($invoice->original_id)) {
                $e[] = 'err_original';
            }

            $original = $invoice->original_id ? Invoice::query()->find($invoice->original_id) : null;

            if ($original) {
                if (! $original->isIssued() || $original->kind !== 'invoice' || $original->scope !== $invoice->scope) {
                    $e[] = 'err_original_mismatch';
                } elseif ($invoice->kind === 'credit') {
                    $credited = (int) Invoice::query()->where('original_id', $original->id)->where('kind', 'credit')
                        ->where('status', 'issued')->whereKeyNot($invoice->id)->sum('total');
                    $debited = (int) Invoice::query()->where('original_id', $original->id)->where('kind', 'debit')
                        ->where('status', 'issued')->sum('total');

                    if ($credited + (int) $invoice->total > (int) $original->total + $debited) {
                        $e[] = 'err_credit_exceeds';
                    }
                }
            }
        }

        if ($invoice->supply_end_date && (! $invoice->supply_date || $invoice->supply_end_date->lt($invoice->supply_date))) {
            $e[] = 'err_supply_end';
        }

        if (! $tax) {
            return array_values(array_unique($e));
        }

        if ((float) $invoice->vat_rate <= 0 && $items->contains(fn (InvoiceItem $i) => $i->tax_category === 'S')) {
            $e[] = 'err_rate';
        }

        if ($mode === 'tax') {
            if ($invoice->scope === 'standard' && blank($invoice->customer_name)) {
                $e[] = 'err_customer_name';
            }

            return array_values(array_unique($e));
        }

        $categories = $items->pluck('tax_category')->unique()->values();

        if ($categories->contains('O') && $categories->count() > 1) {
            $e[] = 'err_oos_mixed';
        }

        foreach ($items as $item) {
            if ($item->tax_category !== 'S' && Codes::exemptionCategory($item->exemption_code) !== $item->tax_category) {
                $e[] = 'err_exemption';
                break;
            }
        }

        $codes = $items->pluck('exemption_code')->filter()->unique();

        if ($codes->intersect(['VATEX-SA-EDU', 'VATEX-SA-HEA'])->isNotEmpty()
            && (blank($invoice->customer_name) || $invoice->customer_id_scheme !== 'NAT' || blank($invoice->customer_id_number))) {
            $e[] = 'err_edu_hea';
        }

        $vat = Text::digits($invoice->customer_vat);

        if ($vat !== '' && ! preg_match('/^3\d{13}3$/', $vat)) {
            $e[] = 'err_customer_vat';
        }

        if (filled($invoice->customer_id_number) && ! preg_match('/^[A-Za-z0-9]+$/', (string) $invoice->customer_id_number)) {
            $e[] = 'err_customer_id';
        }

        if ($invoice->scope === 'standard') {
            if (blank($invoice->customer_name)) {
                $e[] = 'err_customer_name';
            }

            if ($vat === '' && (blank($invoice->customer_id_scheme) || blank($invoice->customer_id_number))) {
                $e[] = 'err_customer_vat_or_id';
            }

            if (strtoupper((string) $invoice->customer_country) === 'SA') {
                if (blank($invoice->customer_street) || blank($invoice->customer_district) || blank($invoice->customer_city)
                    || ! preg_match('/^\d{4}$/', Text::digits($invoice->customer_building))
                    || ! preg_match('/^\d{5}$/', Text::digits($invoice->customer_postal))) {
                    $e[] = 'err_customer_address';
                }
            } elseif (blank($invoice->customer_street) || blank($invoice->customer_city)) {
                $e[] = 'err_customer_address';
            }
        }

        if ($mode === 'phase2') {
            $egs = Egs::for(Config::environment());

            if (! $egs || ! $egs->ready()) {
                $e[] = 'err_egs';
            } elseif (! in_array($invoice->scope, self::scopesFor((string) $egs->invoice_types), true)) {
                $e[] = 'err_scope';
            }
        }

        return array_values(array_unique($e));
    }

    public static function scopesFor(string $types): array
    {
        return array_values(array_filter([
            ($types[0] ?? '0') === '1' ? 'standard' : null,
            ($types[1] ?? '0') === '1' ? 'simplified' : null,
        ]));
    }
}
