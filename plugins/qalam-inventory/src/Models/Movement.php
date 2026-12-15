<?php

namespace QalamInventory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Movement extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['receive', 'adjust', 'transfer_in', 'transfer_out', 'sale', 'return', 'count'];

    protected $table = 'qalam_inv_movements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['change' => 'integer', 'balance' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function kinds(): array
    {
        return collect(self::KINDS)->mapWithKeys(fn ($k) => [$k => __('qalam-inventory::messages.kind_'.$k)])->all();
    }
}
