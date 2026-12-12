<?php

namespace QalamInvoice;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use QalamInvoice\Models\Egs;
use QalamInvoice\Models\Invoice;
use QalamInvoice\Models\InvoiceItem;
use QalamInvoice\Support\Seller;
use App\Core\Documents\Text;
use QalamInvoice\Zatca\Signer;
use QalamInvoice\Zatca\Tlv;
use QalamInvoice\Zatca\Xml;
use RuntimeException;

final class Issuer
{
    public const TIMEZONE = 'Asia/Riyadh';

    public static function issue(Invoice $invoice, bool $submit = true): Invoice
    {
        if (! $invoice->isDraft()) {
            throw new IssueException(['err_not_draft']);
        }

        $mode = Config::mode();
        $seller = Seller::current();
        $invoice->forceFill(['mode' => $mode])->saveQuietly();
        $invoice->recalculate();
        $invoice->refresh();

        $errors = Validator::errors($invoice, $mode, $seller);

        if ($errors !== []) {
            $invoice->forceFill(['mode' => null])->saveQuietly();

            throw new IssueException($errors);
        }

        $issued = DB::transaction(function () use ($invoice, $mode, $seller) {
            $now = Carbon::now(self::TIMEZONE);
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isDraft()) {
                throw new IssueException(['err_not_draft']);
            }

            $values = [
                'number' => Numbering::next($locked->kind, (int) $now->format('Y')),
                'status' => 'issued',
                'mode' => $mode,
                'issue_date' => $now->toDateString(),
                'issued_at' => $now->copy()->setTimezone(config('app.timezone', 'UTC')),
                'issued_by' => auth()->id(),
                'seller' => $seller,
                'public_token' => $locked->public_token ?: Str::random(40),
                'supply_date' => $locked->supply_date ?? ($locked->scope === 'standard' && $mode !== 'nontax' ? $now->toDateString() : null),
                'due_date' => $locked->due_date ?? self::due($now),
            ];

            if ($mode === 'phase1') {
                $values['qr'] = Tlv::phase1(
                    Seller::legalName($seller),
                    $seller['vat'],
                    $now->format('Y-m-d\TH:i:s'),
                    Xml::amount($locked->payable()),
                    Xml::amount((int) $locked->vat),
                );
            }

            if ($mode === 'phase2') {
                $values += self::stamp($locked, $seller, $now, $values);
            }

            $locked->forceFill($values);
            $locked->saveQuietly();

            return $locked;
        });

        if ($mode === 'phase2' && $submit) {
            Submitter::submit($issued);
        }

        \App\Plugins\Hooks::doAction('qalam-invoice.issued', $issued->fresh());

        return $issued->fresh();
    }

    private static function stamp(Invoice $invoice, array $seller, Carbon $now, array $values): array
    {
        $environment = Config::environment();
        $egs = Egs::query()->where('environment', $environment)->lockForUpdate()->first();

        if (! $egs || ! $egs->ready()) {
            throw new IssueException(['err_egs']);
        }

        $certificate = $egs->productionCertificate() ?? throw new RuntimeException('Invalid production certificate.');
        $uuid = (string) Str::uuid();
        $icv = $egs->icv + 1;
        $pih = $egs->previousHash();
        $payload = self::payload($invoice, $seller, [
            'number' => $values['number'],
            'uuid' => $uuid,
            'icv' => $icv,
            'pih' => $pih,
            'issue_date' => $now->toDateString(),
            'issue_time' => $now->format('H:i:s'),
            'supply_date' => $values['supply_date'] instanceof \DateTimeInterface ? $values['supply_date']->format('Y-m-d') : $values['supply_date'],
        ]);
        $signed = Signer::sign(Xml::build($payload), $certificate, $egs->private_key, self::qrFields($payload, $seller), $invoice->scope === 'simplified');

        $egs->forceFill(['icv' => $icv, 'last_hash' => $signed['hash']])->save();

        return [
            'uuid' => $uuid,
            'icv' => $icv,
            'pih' => $pih,
            'hash' => $signed['hash'],
            'qr' => $signed['qr'],
            'xml' => $signed['xml'],
            'egs_id' => $egs->id,
            'environment' => $environment,
            'zatca_status' => 'pending',
        ];
    }

    public static function payload(Invoice $invoice, array $seller, array $meta): array
    {
        $items = $invoice->items()->get();
        $vat = Text::digits($invoice->customer_vat);
        $buyer = [
            'name' => trim((string) $invoice->customer_name),
            'vat' => $vat,
            'id_scheme' => $vat === '' ? (string) $invoice->customer_id_scheme : '',
            'id' => $vat === '' ? (string) $invoice->customer_id_number : '',
            'street' => trim((string) $invoice->customer_street),
            'building' => Text::digits($invoice->customer_building),
            'additional' => Text::digits($invoice->customer_additional),
            'district' => trim((string) $invoice->customer_district),
            'city' => trim((string) $invoice->customer_city),
            'postal' => strtoupper((string) $invoice->customer_country) === 'SA' ? Text::digits($invoice->customer_postal) : trim((string) $invoice->customer_postal),
            'country' => strtoupper((string) ($invoice->customer_country ?: 'SA')),
        ];

        if ($buyer['street'] === '' && $buyer['city'] === '') {
            $buyer = array_merge($buyer, ['street' => '', 'building' => '', 'additional' => '', 'district' => '', 'city' => '', 'postal' => '', 'country' => '']);
        }

        return $meta + [
            'scope' => $invoice->scope,
            'kind' => $invoice->kind,
            'billing_reference' => (string) ($invoice->original_number ?: $invoice->original?->number),
            'reason' => trim((string) $invoice->reason),
            'supply_end_date' => $invoice->supply_end_date?->format('Y-m-d'),
            'payment_means' => (string) $invoice->payment_means,
            'seller' => [
                'name' => Seller::legalName($seller),
                'vat' => $seller['vat'],
                'id_scheme' => $seller['id_scheme'],
                'id' => $seller['id'],
                'street' => $seller['street'],
                'building' => $seller['building'],
                'additional' => $seller['additional'],
                'district' => $seller['district'],
                'city' => $seller['city'],
                'postal' => $seller['postal'],
                'country' => 'SA',
            ],
            'buyer' => $buyer,
            'lines' => $items->map(fn (InvoiceItem $i) => [
                'name' => $i->label(),
                'quantity' => (float) $i->quantity,
                'unit_code' => 'PCE',
                'price' => (float) $i->price_net,
                'discount' => (int) $i->line_discount,
                'net' => (int) $i->line_net,
                'vat' => (int) $i->line_vat,
                'total' => (int) $i->line_total,
                'category' => (string) $i->tax_category,
                'rate' => (float) $i->vat_rate,
            ])->all(),
            'subtotals' => $invoice->subtotals(),
            'totals' => [
                'subtotal' => (int) $invoice->subtotal,
                'vat' => (int) $invoice->vat,
                'total' => (int) $invoice->total,
                'rounding' => (int) $invoice->rounding,
            ],
        ];
    }

    public static function qrFields(array $payload, array $seller): array
    {
        return [
            'seller' => Seller::legalName($seller),
            'vat' => $seller['vat'],
            'timestamp' => $payload['issue_date'].'T'.$payload['issue_time'],
            'total' => Xml::amount($payload['totals']['total'] + (int) ($payload['totals']['rounding'] ?? 0)),
            'vat_total' => Xml::amount($payload['totals']['vat']),
        ];
    }

    private static function due(Carbon $now): ?string
    {
        $days = (int) Config::get()['due_days'];

        return $days > 0 ? $now->copy()->addDays($days)->toDateString() : null;
    }
}
