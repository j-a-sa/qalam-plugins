<?php

namespace QalamInvoice\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvoiceItem extends Model
{
    protected $table = 'qalam_invoice_items';

    protected $guarded = ['id'];

    protected $attributes = ['tax_category' => 'S', 'quantity' => 1, 'unit_price' => 0, 'discount_percent' => 0, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'unit_price' => 'decimal:2',
            'discount_percent' => 'float',
            'price_net' => 'float',
            'vat_rate' => 'float',
            'line_gross' => 'integer',
            'line_discount' => 'integer',
            'line_net' => 'integer',
            'line_vat' => 'integer',
            'line_total' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $guard = function (InvoiceItem $item) {
            $status = Invoice::query()->whereKey($item->invoice_id)->value('status');

            if ($status === 'issued') {
                throw new LogicException('Issued invoices cannot be changed.');
            }
        };

        static::saving($guard);
        static::deleting($guard);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function label(): string
    {
        $ar = trim((string) $this->name_ar);
        $en = trim((string) $this->name_en);

        return $ar !== '' && $en !== '' ? $ar.' | '.$en : ($ar ?: $en);
    }
}
