<?php

namespace QalamStore\Models;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A rating (1–5) and optional text from a customer whose paid order contained the product. */
class Review extends Model
{
    protected $table = 'qalam_store_reviews';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_approved' => 'boolean', 'rating' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return array{average: float, count: int} over approved reviews */
    public static function summary(int $productId): array
    {
        $row = self::query()->where('product_id', $productId)->where('is_approved', true)->selectRaw('AVG(rating) as average, COUNT(*) as total')->first();

        return ['average' => round((float) ($row?->average ?? 0), 1), 'count' => (int) ($row?->total ?? 0)];
    }
}
