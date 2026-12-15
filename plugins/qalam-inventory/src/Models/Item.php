<?php

namespace QalamInventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use QalamInventory\Inventory;

class Item extends Model
{
    protected $table = 'qalam_inv_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'cost' => 'decimal:2', 'reorder_level' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Item $item) {
            $item->sku = $item->sku !== null && trim((string) $item->sku) !== '' ? trim((string) $item->sku) : null;

            if (! $item->store_product_id) {
                $item->store_variant_id = null;
            }
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function stock(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class)->latest('id');
    }

    public function linked(): bool
    {
        return (bool) $this->store_product_id && Inventory::storeActive();
    }

    public function total(): int
    {
        return Inventory::total($this);
    }

    public function isLow(): bool
    {
        return $this->reorder_level > 0 && $this->total() <= $this->reorder_level;
    }

    public function getStoreLinkAttribute(): ?string
    {
        return $this->store_product_id ? self::linkKey((int) $this->store_product_id, $this->store_variant_id ? (int) $this->store_variant_id : null) : null;
    }

    public function setStoreLinkAttribute(mixed $value): void
    {
        [$product, $variant] = array_pad(explode(':', (string) $value, 2), 2, '0');
        $this->attributes['store_product_id'] = (int) $product > 0 ? (int) $product : null;
        $this->attributes['store_variant_id'] = (int) $product > 0 && (int) $variant > 0 ? (int) $variant : null;
    }

    public static function linkKey(?int $productId, ?int $variantId): string
    {
        return (int) $productId.':'.(int) $variantId;
    }
}
