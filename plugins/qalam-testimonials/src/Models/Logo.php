<?php

namespace QalamTestimonials\Models;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use QalamTestimonials\Locales;

class Logo extends Model
{
    protected $table = 'qalam_testimonial_logos';

    protected $fillable = ['name', 'names', 'image', 'url', 'sort', 'is_active'];

    protected function casts(): array
    {
        return [
            // Client name per language: {"ar": "…", "en": "…"}. "name" keeps the default-language name.
            'names' => 'array',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Logo $logo) {
            $names = array_filter(array_map(fn ($v) => trim((string) $v), (array) ($logo->names ?? [])), fn ($v) => $v !== '');
            $default = Locales::default();

            // A plain "name" (1.0.x code, imports) still lands in the default language.
            if (! isset($names[$default]) && trim((string) $logo->name) !== '' && $logo->isDirty('name')) {
                $names[$default] = trim((string) $logo->name);
            }

            $logo->names = $names ?: null;
            $logo->name = $names[$default] ?? (reset($names) ?: (string) $logo->name);
        });
        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    /** Visitor's language → default language → stored name → built-in "Client logo" in the visitor's language. */
    public function displayName(?string $locale = null): string
    {
        $names = (array) ($this->names ?? []);

        foreach (array_unique([$locale ?? app()->getLocale(), Locales::default()]) as $code) {
            if (trim((string) ($names[$code] ?? '')) !== '') {
                return trim((string) $names[$code]);
            }
        }

        return trim((string) $this->name) !== '' ? trim((string) $this->name) : (string) __('qalam-testimonials::messages.client_logo');
    }

    public function imageUrl(): string
    {
        return Storage::disk('uploads')->url($this->image);
    }
}
