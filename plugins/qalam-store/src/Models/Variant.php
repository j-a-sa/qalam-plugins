<?php

namespace QalamStore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One option of a product (size, colour or both), with its own SKU and optionally its own price and stock. */
class Variant extends Model
{
    public $timestamps = false;

    protected $table = 'qalam_store_variants';

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['price' => 'integer', 'stock' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\App\Core\Cache\PageCache::class)->flush()));
        static::deleted(fn () => \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\App\Core\Cache\PageCache::class)->flush()));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function inStock(int $quantity = 1): bool
    {
        return $this->stock === null || $this->stock >= $quantity;
    }
}
