<?php

namespace QalamStore\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use App\Core\Content\Addresses;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use QalamStore\Support\Money;

class Product extends Model
{
    protected $table = 'qalam_store_products';

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['images' => 'array', 'is_active' => 'boolean', 'is_featured' => 'boolean', 'is_gift_card' => 'boolean', 'price' => 'integer', 'compare_price' => 'integer', 'stock' => 'integer', 'subscription_renewals' => 'integer', 'subscription_signup_fee' => 'integer', 'subscription_trial_days' => 'integer'];
    }

    /** Sold as a subscription: paid every billing period instead of once. */
    public function isSubscription(): bool
    {
        return \QalamStore\Subscriptions\Interval::valid($this->subscription_interval);
    }

    protected static function booted(): void
    {
        static::saving(function (Product $p) {
            $base = ArabicText::slug((string) ($p->slug ?: $p->name)) ?: 'product';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($p->id)->exists()) {
                $slug = $base.'-'.$i++;
            }

            $p->slug = $slug;
        });

        static::saved(function (Product $p) {
            app(PageCache::class)->flush();
            \App\Plugins\Hooks::doAction('qalam-store.product_saved', $p);
            self::moved(
                $p->getOriginal('slug') !== null && $p->getOriginal('is_active') ? (string) $p->getOriginal('slug') : null,
                $p->is_active ? $p->slug : null,
            );
        });
        static::deleted(function (Product $p) {
            app(PageCache::class)->flush();
            \App\Plugins\Hooks::doAction('qalam-store.product_deleted', $p);
            self::moved($p->is_active ? $p->slug : null, null);
        });
    }

    public static function moveStock(int $productId, ?int $variantId, int $by): void
    {
        $query = $variantId ? Variant::query()->whereKey($variantId) : static::query()->whereKey($productId);
        $query->clone()->whereNotNull('stock')->increment('stock', $by);
        $after = $query->value('stock');

        if ($after !== null && ($by < 0 ? $after <= 0 : $after - $by <= 0)) {
            \Illuminate\Support\Facades\DB::afterCommit(fn () => app(PageCache::class)->flush());
        }
    }

    private static function moved(?string $before, ?string $after): void
    {
        foreach (Locales::enabled() as $locale) {
            Addresses::changed($before === null ? null : self::address($before, $locale), $after === null ? null : self::address($after, $locale));
        }
    }

    private static function address(string $slug, string $locale): string
    {
        $plugin = app(\App\Plugins\PluginManager::class)->instance('qalam-store');
        $path = '/'.($plugin ? $plugin->base() : 'store').'/'.rawurlencode($slug);

        return in_array($locale, Locales::prefixed(), true) ? '/'.$locale.$path : $path;
    }

    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class)->orderBy('sort')->orderBy('id');
    }

    /** The options a visitor can choose; a product with any of them is bought as one of them. */
    public function options()
    {
        return $this->variants->where('is_active', true)->values();
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function categories(): array
    {
        return static::query()->visible()->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category')->all();
    }

    public function inStock(int $quantity = 1): bool
    {
        $options = $this->options();

        if ($options->isNotEmpty()) {
            return $options->contains(fn (Variant $v) => $v->inStock($quantity));
        }

        return $this->stock === null || $this->stock >= $quantity;
    }

    /** The lowest price a visitor can pay, and whether the options differ in price ("from ..."). */
    public function fromPrice(): array
    {
        $prices = $this->options()->map(fn (Variant $v) => $v->price ?? $this->price);

        return $prices->isEmpty() ? [$this->price, false] : [(int) $prices->min(), $prices->unique()->count() > 1];
    }

    public function imageUrl(?string $path): ?string
    {
        return $path ? Storage::disk('uploads')->url($path) : null;
    }

    public function toCard(string $base): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'url' => Locales::url('/'.$base.'/'.rawurlencode($this->slug)),
            'category' => (string) $this->category,
            'summary' => (string) $this->summary,
            'price' => Money::format($this->fromPrice()[0]),
            'from' => $this->fromPrice()[1],
            'compare_price' => $this->compare_price && $this->compare_price > $this->fromPrice()[0] && ! $this->fromPrice()[1] ? Money::format($this->compare_price) : null,
            'cover' => $this->imageUrl($this->cover ?: ($this->images[0] ?? null)),
            'in_stock' => $this->inStock(),
            'featured' => $this->is_featured,
            'per' => $this->isSubscription() ? \QalamStore\Subscriptions\Interval::per($this->subscription_interval) : null,
        ];
    }

    public function toPage(string $base): array
    {
        return $this->toCard($base) + [
            'description' => nl2br(e((string) $this->description), false),
            'sku' => (string) $this->sku,
            'images' => array_values(array_filter(array_map(fn ($p) => $this->imageUrl($p), array_merge(array_filter([$this->cover]), (array) $this->images)))),
            'price_raw' => Money::decimal($this->price),
            'stock' => $this->stock,
            'subscription' => $this->isSubscription() ? \QalamStore\Subscriptions\Terms::describe(\QalamStore\Subscriptions\Terms::of($this, null), null, false) : null,
            'variants' => $this->options()->map(fn (Variant $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'price' => Money::format($v->price ?? $this->price),
                'sku' => (string) ($v->sku ?: $this->sku),
                'in_stock' => $v->inStock(),
                'max' => $v->stock === null ? 99 : max(0, min(99, $v->stock)),
            ])->all(),
        ];
    }
}
