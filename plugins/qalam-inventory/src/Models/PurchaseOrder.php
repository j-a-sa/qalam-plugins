<?php

namespace QalamInventory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class PurchaseOrder extends Model
{
    public const STATUSES = ['draft', 'ordered', 'partial', 'received', 'cancelled'];

    protected $table = 'qalam_inv_purchase_orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['order_date' => 'date', 'expected_date' => 'date', 'ordered_at' => 'datetime', 'received_at' => 'datetime', 'total' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::creating(function (PurchaseOrder $order) {
            $order->status ??= 'draft';
            $order->order_date ??= today();
            $order->number ??= self::nextNumber();
        });
    }

    public static function nextNumber(): string
    {
        $prefix = 'PO-'.now()->format('Y').'-';

        return DB::transaction(function () use ($prefix) {
            $last = static::query()->where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('id')->value('number');
            $next = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

            return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('sort')->orderBy('id');
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function canReceive(): bool
    {
        return in_array($this->status, ['ordered', 'partial'], true);
    }

    public function recalculate(): void
    {
        $this->forceFill(['total' => round((float) $this->lines()->get()->sum(fn ($l) => $l->quantity * (float) $l->unit_cost), 2)])->save();
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-inventory::messages.po_'.$s)])->all();
    }
}
