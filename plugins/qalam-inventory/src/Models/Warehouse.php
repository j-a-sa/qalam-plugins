<?php

namespace QalamInventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $table = 'qalam_inv_warehouses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_online' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Warehouse $warehouse) {
            $warehouse->code = $warehouse->code !== null && trim((string) $warehouse->code) !== '' ? mb_strtoupper(trim((string) $warehouse->code)) : null;
        });

        static::saved(function (Warehouse $warehouse) {
            if ($warehouse->is_online) {
                static::query()->whereKeyNot($warehouse->id)->where('is_online', true)->update(['is_online' => false]);
            }
        });
    }

    public function stock(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function branchName(): ?string
    {
        if (! $this->branch_id || ! \QalamInventory\Inventory::branchesActive()) {
            return null;
        }

        return \QalamBranches\Models\Branch::query()->whereKey($this->branch_id)->value('name');
    }

    public static function online(): ?self
    {
        return static::query()->where('is_online', true)->first();
    }
}
