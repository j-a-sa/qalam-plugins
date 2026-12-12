<?php

namespace QalamQuotations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'qalam_quotation_products';

    protected $guarded = ['id'];

    protected $attributes = ['taxable' => true, 'is_active' => true, 'price' => 0, 'sort' => 0];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'taxable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function label(): string
    {
        $name = $this->name_ar.($this->name_en ? ' — '.$this->name_en : '');

        return ($this->sku ? '['.$this->sku.'] ' : '').$name.' · '.number_format((float) $this->price, 2);
    }

    public function toLine(): array
    {
        return [
            'product_id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'description' => $this->description,
            'sku' => $this->sku,
            'unit_ar' => $this->unit_ar,
            'unit_en' => $this->unit_en,
            'unit_price' => number_format((float) $this->price, 2, '.', ''),
            'taxable' => (bool) $this->taxable,
        ];
    }

    public static function importFromStore(): int
    {
        if (! class_exists(\QalamStore\Models\Product::class)) {
            return 0;
        }

        $count = 0;

        foreach (\QalamStore\Models\Product::query()->orderBy('sort')->get() as $source) {
            static::syncFromStore($source);
            $count++;
        }

        return $count;
    }

    /** Keeps the quotation catalogue entry of a store product the same as the product (one product list). */
    public static function syncFromStore(object $source): void
    {
        static::query()->updateOrCreate(['store_product_id' => $source->id], [
            'name_ar' => $source->name,
            'sku' => $source->sku,
            'price' => number_format(((int) $source->price) / 100, 2, '.', ''),
            'description' => $source->summary,
            'is_active' => (bool) $source->is_active,
        ]);
    }
}
