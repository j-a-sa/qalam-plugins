<?php

namespace QalamMemberships\Models;

use App\Core\Arabic\ArabicText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $table = 'qalam_member_plans';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['features' => 'array', 'is_free' => 'boolean', 'is_active' => 'boolean', 'is_featured' => 'boolean', 'duration_days' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::saving(function (Plan $plan) {
            $base = ArabicText::slug((string) ($plan->slug ?: $plan->name)) ?: 'plan';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($plan->id)->exists()) {
                $slug = $base.'-'.$i++;
            }

            $plan->slug = $slug;
        });
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'price' => $this->is_free ? __('qalam-memberships::messages.free') : self::displayPrice((string) $this->price),
            'period' => $this->duration_days ? __('qalam-memberships::messages.for_days', ['days' => $this->duration_days]) : __('qalam-memberships::messages.lifetime'),
            'summary' => (string) $this->summary,
            'features' => array_values(array_filter(array_map(fn ($f) => is_array($f) ? ($f['text'] ?? '') : (string) $f, (array) $this->features))),
            'featured' => $this->is_featured,
        ];
    }

    public static function displayPrice(string $price): string
    {
        $price = trim($price);

        if (preg_match('/^[\d٠-٩][\d٠-٩.,٫٬\s]*$/u', $price)) {
            return __('qalam-memberships::messages.price_amount', ['amount' => $price, 'currency' => \App\Core\Business\Currency::symbol()]);
        }

        return $price;
    }
}
