<?php

namespace QalamInventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $table = 'qalam_inv_suppliers';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (Supplier $supplier) {
            $supplier->email = $supplier->email ? mb_strtolower(trim((string) $supplier->email)) : null;
        });
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
