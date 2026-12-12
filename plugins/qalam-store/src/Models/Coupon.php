<?php

namespace QalamStore\Models;

use Illuminate\Database\Eloquent\Model;

/** A discount code: a percentage or a fixed amount off the products, or free shipping. */
class Coupon extends Model
{
    public const TYPES = ['percent', 'fixed', 'free_shipping'];

    protected $table = 'qalam_store_coupons';

    protected $fillable = ['code', 'type', 'value', 'min_subtotal', 'max_uses', 'used', 'starts_at', 'ends_at', 'is_active'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'min_subtotal' => 'integer', 'max_uses' => 'integer', 'used' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn (Coupon $coupon) => $coupon->code = self::normalize((string) $coupon->code));
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', $code));
    }

    public static function lookup(string $code): ?self
    {
        $code = self::normalize($code);

        return $code === '' ? null : static::query()->where('code', $code)->first();
    }

    /** Why the code cannot be used on a cart with this subtotal (a message key), or null when it can. */
    public function problem(int $subtotal): ?string
    {
        return match (true) {
            ! $this->is_active => 'coupon_invalid',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'coupon_invalid',
            $this->ends_at !== null && $this->ends_at->isPast() => 'coupon_expired',
            $this->max_uses !== null && $this->used >= $this->max_uses => 'coupon_used_up',
            $this->min_subtotal !== null && $subtotal < $this->min_subtotal => 'coupon_minimum',
            default => null,
        };
    }

    /** The amount taken off the products, in halalas (free shipping takes nothing off the products). */
    public function discountOn(int $subtotal): int
    {
        return match ($this->type) {
            'percent' => (int) round($subtotal * min(100, $this->value) / 100),
            'fixed' => min($subtotal, $this->value),
            default => 0,
        };
    }
}
