<?php

namespace QalamAds\Models;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Ad extends Model
{
    public const ZONES = ['top', 'before_content', 'in_content', 'after_content', 'footer', 'block'];

    protected $table = 'qalam_ads';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean', 'new_tab' => 'boolean', 'weight' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(function (Ad $ad) {
            if ($ad->wasChanged(array_diff(array_keys($ad->getAttributes()), ['impressions', 'clicks', 'updated_at'])) || $ad->wasRecentlyCreated) {
                app(PageCache::class)->flush();
            }
        });
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public static function zones(): array
    {
        return collect(self::ZONES)->mapWithKeys(fn ($z) => [$z => __('qalam-ads::messages.zone_'.$z)])->all();
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function ctr(): string
    {
        return $this->impressions > 0 ? number_format($this->clicks / $this->impressions * 100, 2).'%' : '—';
    }

    public function payload(): array
    {
        $disk = Storage::disk('uploads');

        return array_filter([
            'id' => $this->id,
            'w' => max(1, $this->weight),
            'type' => $this->type,
            'img' => $this->type === 'image' && $this->image ? $disk->url($this->image) : null,
            'mimg' => $this->type === 'image' && $this->image_mobile ? $disk->url($this->image_mobile) : null,
            'alt' => (string) $this->alt,
            'href' => $this->type === 'image' && $this->link ? url('/qalam-ads/c/'.$this->id) : null,
            'blank' => $this->new_tab,
            'html' => $this->type === 'html' ? (string) $this->html : null,
            'from' => $this->starts_at?->getTimestamp(),
            'to' => $this->ends_at?->getTimestamp(),
        ], fn ($v) => $v !== null && $v !== '');
    }
}
