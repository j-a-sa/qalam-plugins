<?php

namespace QalamInvoice\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use QalamInvoice\Config;
use QalamInvoice\Support\Calculator;
use QalamInvoice\Zatca\Codes;

class Invoice extends Model
{
    public const KINDS = ['invoice', 'credit', 'debit'];

    public const SCOPES = ['standard', 'simplified'];

    public const ZATCA_STATUSES = ['pending', 'cleared', 'reported', 'rejected', 'failed'];

    public const MUTABLE_AFTER_ISSUE = ['zatca_status', 'xml', 'qr', 'zatca_messages', 'submitted_at', 'attempts', 'sent_at', 'updated_at'];

    protected $table = 'qalam_invoices';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'issued_at' => 'datetime',
            'supply_date' => 'date',
            'supply_end_date' => 'date',
            'due_date' => 'date',
            'original_date' => 'date',
            'submitted_at' => 'datetime',
            'sent_at' => 'datetime',
            'prices_include_vat' => 'boolean',
            'vat_rate' => 'float',
            'display' => 'array',
            'seller' => 'array',
            'zatca_messages' => 'array',
            'gross' => 'integer',
            'discount' => 'integer',
            'subtotal' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
            'icv' => 'integer',
            'attempts' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $i) {
            $config = Config::get();
            $i->kind ??= 'invoice';
            $i->scope ??= in_array($config['default_scope'], Config::scopes(), true) ? $config['default_scope'] : Config::scopes()[0];
            $i->status = 'draft';
            $i->number = null;
            $i->vat_rate ??= Config::mode() === 'nontax' ? 0 : \App\Core\Business\Vat::rate();
            $i->prices_include_vat ??= \App\Core\Business\Vat::inclusive();
            $i->payment_means ??= (string) $config['payment_means'];
            $i->customer_country ??= 'SA';
            $i->created_by ??= auth()->id();
        });

        static::updating(function (Invoice $i) {
            if ($i->getOriginal('status') === 'issued' && array_diff(array_keys($i->getDirty()), self::MUTABLE_AFTER_ISSUE) !== []) {
                throw new LogicException('Issued invoices cannot be changed.');
            }
        });

        static::deleting(function (Invoice $i) {
            if ($i->getOriginal('status') === 'issued') {
                throw new LogicException('Issued invoices cannot be deleted.');
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'invoice_id')->orderBy('sort')->orderBy('id');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(self::class, 'original_id');
    }

    public function egs(): BelongsTo
    {
        return $this->belongsTo(Egs::class, 'egs_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class, 'invoice_id')->latest('id');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isIssued(): bool
    {
        return $this->status === 'issued';
    }

    public function effectiveMode(): string
    {
        return $this->mode ?: Config::mode();
    }

    public function isTax(): bool
    {
        return $this->effectiveMode() !== 'nontax';
    }

    public function displayNumber(): string
    {
        return $this->number ?: 'DRAFT-'.$this->id;
    }

    public function recalculate(): void
    {
        if (! $this->isDraft()) {
            return;
        }

        $items = $this->items()->get();
        $rate = $this->isTax() ? (float) $this->vat_rate : 0.0;
        $result = Calculator::document(
            $items->mapWithKeys(fn (InvoiceItem $i) => [$i->id => [
                'quantity' => $i->quantity,
                'unit_price' => $i->unit_price,
                'discount_percent' => $i->discount_percent,
                'tax_category' => $this->isTax() ? $i->tax_category : 'O',
                'exemption_code' => $i->exemption_code,
            ]])->all(),
            $rate,
            (bool) $this->prices_include_vat,
        );

        foreach ($items as $item) {
            $line = $result['lines'][$item->id];
            $item->forceFill([
                'price_net' => $line['price'],
                'vat_rate' => $line['rate'],
                'line_gross' => $line['gross'],
                'line_discount' => $line['discount'],
                'line_net' => $line['net'],
                'line_vat' => $line['vat'],
                'line_total' => $line['total'],
            ])->saveQuietly();
        }

        $this->forceFill([
            'gross' => $result['gross'],
            'discount' => $result['discount'],
            'subtotal' => $result['subtotal'],
            'vat' => $result['vat'],
            'total' => $result['total'],
            // A store invoice's rounding matches the amount the customer paid (StoreBridge).
            'rounding' => $this->store_order_id ? (int) $this->rounding : $result['rounding'],
        ])->saveQuietly();
    }

    public function payable(): int
    {
        return (int) $this->total + (int) $this->rounding;
    }

    public function subtotals(): array
    {
        $groups = [];

        foreach ($this->items as $item) {
            $category = $this->isTax() ? (string) $item->tax_category : 'O';
            $key = $category.'|'.number_format((float) $item->vat_rate, 2, '.', '').'|'.$item->exemption_code;
            $groups[$key] ??= [
                'category' => $category,
                'rate' => (float) $item->vat_rate,
                'exemption_code' => $category === 'S' ? null : $item->exemption_code,
                'exemption_reason' => $category === 'S' ? null : Codes::exemptionText($item->exemption_code, $item->exemption_reason),
                'taxable' => 0,
                'vat' => 0,
            ];
            $groups[$key]['taxable'] += (int) $item->line_net;
        }

        foreach ($groups as $k => $g) {
            $groups[$k]['vat'] = (int) round($g['taxable'] * $g['rate'] / 100);
        }

        return array_values($groups);
    }

    public function filename(string $extension = 'pdf'): string
    {
        return $this->kind.'-'.preg_replace('/[^A-Za-z0-9\-]/', '', $this->displayNumber()).'.'.$extension;
    }

    public function duplicate(): self
    {
        $copy = $this->replicate([
            'number', 'status', 'zatca_status', 'mode', 'issue_date', 'issued_at', 'uuid', 'icv', 'pih', 'hash', 'qr', 'xml',
            'egs_id', 'environment', 'zatca_messages', 'submitted_at', 'attempts', 'sent_at', 'issued_by', 'created_by', 'seller',
            'public_token', 'store_order_id', 'rounding',
        ]);
        $copy->save();

        foreach ($this->items as $item) {
            $copy->items()->create($item->replicate(['invoice_id'])->getAttributes());
        }

        $copy->recalculate();

        return $copy;
    }

    /** A draft invoice for a Qalam Bookings booking: its service or event at the amount set there (per seat for events). */
    public static function fromBooking(object $booking): self
    {
        $item = $booking->service ?? $booking->event;
        $invoice = static::query()->create([
            'customer_name' => trim((string) $booking->name),
            'customer_phone' => $booking->phone,
            'customer_email' => $booking->email,
            'notes_ar' => 'حجز رقم '.$booking->id.' — '.qalam_date($booking->starts_at, true, 'ar'),
            'notes_en' => 'Booking '.$booking->id.' — '.qalam_date($booking->starts_at, true, 'en'),
        ]);

        $invoice->items()->create([
            'name_ar' => (string) ($item?->name ?? $item?->title ?? ''),
            'quantity' => $booking->event_id ? max(1, (int) ($booking->seats ?? 1)) : 1,
            'unit_price' => number_format(((int) ($item?->price_amount ?? 0)) / 100, 2, '.', ''),
            'tax_category' => 'S',
            'sort' => 0,
        ]);

        $invoice->recalculate();

        return $invoice;
    }

    public static function fromQuotation(object $quotation): self
    {
        $invoice = static::query()->create([
            'quotation_id' => $quotation->id,
            'customer_name' => trim((string) ($quotation->customer_company ?: $quotation->customer_name)),
            'customer_vat' => $quotation->customer_vat,
            'customer_id_scheme' => filled($quotation->customer_cr) && blank($quotation->customer_vat) ? 'CRN' : null,
            'customer_id_number' => filled($quotation->customer_cr) && blank($quotation->customer_vat) ? preg_replace('/\D/', '', (string) $quotation->customer_cr) : null,
            'customer_street' => $quotation->customer_address,
            'customer_phone' => $quotation->customer_phone,
            'customer_email' => $quotation->customer_email,
            'prices_include_vat' => (bool) $quotation->prices_include_vat,
            'vat_rate' => $quotation->vat_rate !== null ? (float) $quotation->vat_rate : \App\Core\Business\Vat::rate(),
            'notes_ar' => $quotation->notes_ar,
            'notes_en' => $quotation->notes_en,
            'terms_ar' => $quotation->terms_ar,
            'terms_en' => $quotation->terms_en,
        ]);

        foreach ($quotation->items as $n => $item) {
            $invoice->items()->create([
                'name_ar' => $item->name_ar,
                'name_en' => $item->name_en,
                'description' => $item->description,
                'sku' => $item->sku,
                'unit_ar' => $item->unit_ar,
                'unit_en' => $item->unit_en,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount_percent' => $item->discount_percent,
                'tax_category' => $item->taxable ? 'S' : 'O',
                'exemption_code' => $item->taxable ? null : 'VATEX-SA-OOS',
                'sort' => $n,
            ]);
        }

        $invoice->recalculate();

        return $invoice;
    }

    public function adjustment(string $kind): self
    {
        $note = $this->replicate([
            'number', 'status', 'zatca_status', 'mode', 'issue_date', 'issued_at', 'uuid', 'icv', 'pih', 'hash', 'qr', 'xml',
            'egs_id', 'environment', 'zatca_messages', 'submitted_at', 'attempts', 'sent_at', 'issued_by', 'created_by', 'seller',
            'due_date', 'quotation_id', 'public_token', 'rounding',
        ]);
        $note->kind = $kind;
        $note->original_id = $this->id;
        $note->original_number = $this->number;
        $note->original_date = $this->issue_date;
        $note->reason = null;
        $note->save();

        foreach ($this->items as $item) {
            $note->items()->create($item->replicate(['invoice_id'])->getAttributes());
        }

        $note->recalculate();

        return $note;
    }
}
