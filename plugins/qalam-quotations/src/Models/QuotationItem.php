<?php

namespace QalamQuotations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationItem extends Model
{
    protected $table = 'qalam_quotation_items';

    protected $guarded = ['id'];

    protected $attributes = ['taxable' => true, 'quantity' => 1, 'unit_price' => 0, 'discount_percent' => 0, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'unit_price' => 'decimal:2',
            'discount_percent' => 'float',
            'taxable' => 'boolean',
            'line_discount' => 'integer',
            'line_vat' => 'integer',
            'line_total' => 'integer',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }
}
