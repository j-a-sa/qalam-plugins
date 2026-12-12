<?php

namespace QalamPopups\Models;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use QalamPopups\Locales;

class Popup extends Model
{
    /** Visitor-facing texts stored per language in "texts": {"ar": {"title": …, "body": …}, "en": {…}}. */
    public const TEXTS = ['title', 'body', 'button', 'success'];

    protected $table = 'qalam_popups';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['texts' => 'array', 'devices' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean', 'trigger_value' => 'integer', 'frequency_days' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Popup $popup) {
            $popup->texts = self::clean((array) ($popup->texts ?? [])) ?: null;
        });
        static::saved(function (Popup $popup) {
            if ($popup->wasRecentlyCreated || $popup->wasChanged(array_diff(array_keys($popup->getAttributes()), ['views', 'conversions', 'updated_at']))) {
                app(PageCache::class)->flush();
            }
        });
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    /**
     * Trims every text and drops empty values and languages.
     *
     * @return array<string, array<string, string>>
     */
    public static function clean(array $texts): array
    {
        $clean = [];

        foreach ($texts as $code => $fields) {
            if (! is_string($code) || ! is_array($fields)) {
                continue;
            }

            foreach (self::TEXTS as $field) {
                $value = trim((string) ($fields[$field] ?? ''));

                if ($value !== '') {
                    $clean[$code][$field] = $value;
                }
            }
        }

        return $clean;
    }

    /**
     * Visitor's language, then the default language, then '' (the caller then uses its built-in
     * text in the visitor's language: "Subscribe", "Copy code", "Thank you!", …).
     */
    public function text(string $field, ?string $locale = null): string
    {
        $texts = self::clean((array) ($this->texts ?? []));

        foreach (array_unique([$locale ?? app()->getLocale(), Locales::default()]) as $code) {
            if (($texts[$code][$field] ?? '') !== '') {
                return $texts[$code][$field];
            }
        }

        return '';
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()->addHour()));
    }

    public function rate(): string
    {
        return $this->views > 0 ? number_format($this->conversions / $this->views * 100, 1).'%' : '—';
    }


    public function payload(?string $locale = null): array
    {
        $lines = fn (?string $t) => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $t)), 'strlen'));

        return [
            'id' => $this->id,
            'layout' => in_array($this->layout, ['modal', 'slide', 'bar'], true) ? $this->layout : 'modal',
            'title' => $this->text('title', $locale),
            'body' => $this->text('body', $locale),
            'image' => $this->image ? Storage::disk('uploads')->url($this->image) : null,
            'goal' => in_array($this->goal, ['email', 'link', 'coupon', 'notice'], true) ? $this->goal : 'notice',
            'button' => $this->text('button', $locale),
            'link' => $this->goal === 'link' && preg_match('~^(https?://|/)~', (string) $this->link) ? $this->link : null,
            'coupon' => $this->goal === 'coupon' ? (string) $this->coupon : null,
            'success' => $this->text('success', $locale),
            'trigger' => in_array($this->trigger, ['delay', 'scroll', 'exit', 'load'], true) ? $this->trigger : 'delay',
            'value' => (int) $this->trigger_value,
            'days' => (int) $this->frequency_days,
            'include' => $lines($this->include_paths),
            'exclude' => $lines($this->exclude_paths),
            'devices' => array_values((array) $this->devices),
            'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $this->color) ? $this->color : null,
            'from' => $this->starts_at?->getTimestamp(),
            'to' => $this->ends_at?->getTimestamp(),
        ];
    }
}
