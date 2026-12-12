<?php

namespace QalamListings\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use App\Core\Content\Addresses;
use App\Plugins\PluginManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Listing extends Model
{
    public const OFFERS = ['sale', 'rent'];

    public const PERIODS = ['year', 'month', 'day'];

    public const STATUSES = ['available', 'reserved', 'closed'];

    protected $table = 'qalam_listings';

    protected $fillable = ['title', 'slug', 'locale', 'kind', 'offer', 'price', 'period', 'city', 'district', 'area', 'specs', 'lat', 'lng', 'cover', 'images', 'summary', 'body', 'status', 'is_featured', 'is_published', 'sort'];

    protected $attributes = ['is_published' => true, 'status' => 'available'];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'images' => 'array',
            'price' => 'integer',
            'area' => 'integer',
            'lat' => 'float',
            'lng' => 'float',
            'is_featured' => 'boolean',
            'is_published' => 'boolean',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Listing $listing) {
            $base = ArabicText::slug((string) ($listing->slug ?: $listing->title)) ?: 'listing';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($listing->getKey())->exists()) {
                $slug = $base.'-'.$i++;
            }

            $listing->slug = $slug;
            $listing->offer = in_array($listing->offer, self::OFFERS, true) ? $listing->offer : null;
            $listing->period = $listing->offer === 'rent' && in_array($listing->period, self::PERIODS, true) ? $listing->period : null;
            $listing->status = in_array($listing->status, self::STATUSES, true) ? $listing->status : 'available';
        });

        static::saved(function (Listing $listing) {
            app(PageCache::class)->flush();
            Addresses::changed(
                $listing->getOriginal('slug') !== null && $listing->getOriginal('is_published') ? self::address((string) $listing->getOriginal('slug')) : null,
                $listing->is_published ? self::address($listing->slug) : null,
            );
        });

        static::deleted(function (Listing $listing) {
            app(PageCache::class)->flush();
            Addresses::changed($listing->is_published ? self::address($listing->slug) : null, null);
        });
    }

    private static function address(string $slug): string
    {
        $plugin = app(PluginManager::class)->instance('qalam-listings');

        return '/'.($plugin ? $plugin->base() : 'listings').'/'.rawurlencode($slug);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeForLocale(Builder $query, ?string $locale = null): Builder
    {
        $locale ??= app()->getLocale();

        return static::query()->visible()->where('locale', $locale)->exists()
            ? $query->where('locale', $locale)
            : $query;
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id');
    }

    public static function values(string $column): array
    {
        return static::query()->visible()->forLocale()->whereNotNull($column)->where($column, '!=', '')->distinct()->orderBy($column)->pluck($column)->all();
    }

    public function priceText(): string
    {
        if (! $this->price) {
            return __('qalam-listings::messages.on_request');
        }

        $plugin = app(PluginManager::class)->instance('qalam-listings');
        $locale = app()->getLocale();
        $currency = trim((string) ($plugin?->setting('currency_'.$locale) ?: $plugin?->setting('currency_ar') ?: ''));

        return trim(number_format($this->price).' '.$currency);
    }

    public function periodText(): string
    {
        return $this->price && $this->period ? __('qalam-listings::messages.per_'.$this->period) : '';
    }

    public function areaText(): string
    {
        if (! $this->area) {
            return '';
        }

        $plugin = app(PluginManager::class)->instance('qalam-listings');
        $locale = app()->getLocale();
        $unit = trim((string) ($plugin?->setting('area_unit_'.$locale) ?: $plugin?->setting('area_unit_ar') ?: ''));

        return trim(number_format($this->area).' '.$unit);
    }

    public function facts(): array
    {
        $facts = [];

        foreach ((array) $this->specs as $spec) {
            $label = trim((string) ($spec['label'] ?? ''));
            $value = trim((string) ($spec['value'] ?? ''));

            if ($label !== '' && $value !== '') {
                $facts[] = ['label' => $label, 'value' => $value];
            }
        }

        return $facts;
    }

    public function hasLocation(): bool
    {
        return $this->lat !== null && $this->lng !== null
            && abs((float) $this->lat) <= 90 && abs((float) $this->lng) <= 180
            && ((float) $this->lat !== 0.0 || (float) $this->lng !== 0.0);
    }

    public function toCard(string $base): array
    {
        $disk = Storage::disk('uploads');

        return [
            'title' => $this->title,
            'url' => url('/'.$base.'/'.$this->slug),
            'kind' => (string) $this->kind,
            'offer' => $this->offer ? __('qalam-listings::messages.'.$this->offer) : '',
            'price' => $this->priceText(),
            'period' => $this->periodText(),
            'place' => implode(qalam_dir() === 'rtl' ? '، ' : ', ', array_filter([(string) $this->district, (string) $this->city])),
            'area' => $this->areaText(),
            'facts' => array_slice($this->facts(), 0, 3),
            'summary' => (string) $this->summary,
            'cover' => $this->cover ? $disk->url($this->cover) : null,
            'featured' => $this->is_featured,
            'status' => $this->status,
            'status_label' => $this->status === 'available' ? '' : __('qalam-listings::messages.'.$this->status),
        ];
    }

    public function toPage(string $base): array
    {
        $disk = Storage::disk('uploads');
        $facts = $this->facts();

        if ($this->area) {
            array_unshift($facts, ['label' => __('qalam-listings::messages.area'), 'value' => $this->areaText()]);
        }

        foreach (['city', 'district', 'kind'] as $column) {
            if (filled($this->{$column})) {
                array_unshift($facts, ['label' => __('qalam-listings::messages.'.$column), 'value' => (string) $this->{$column}]);
            }
        }

        return ['facts' => $facts] + $this->toCard($base) + [
            'body' => nl2br(e((string) $this->body)),
            'images' => collect((array) $this->images)->filter(fn ($p) => is_string($p) && $p !== '')->map(fn ($p) => $disk->url($p))->values()->all(),
            'lat' => $this->hasLocation() ? (float) $this->lat : null,
            'lng' => $this->hasLocation() ? (float) $this->lng : null,
            'locale' => $this->locale,
            'dir' => qalam_dir($this->locale),
        ];
    }
}
