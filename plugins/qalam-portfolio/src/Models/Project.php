<?php

namespace QalamPortfolio\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use App\Core\Content\Addresses;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Project extends Model
{
    protected $table = 'qalam_portfolio_projects';

    protected $fillable = ['title', 'slug', 'locale', 'category', 'client', 'year', 'link', 'cover', 'images', 'summary', 'body', 'is_featured', 'is_published', 'sort'];

    protected $attributes = ['is_published' => true];

    protected function casts(): array
    {
        return [
            'images' => 'array',
            'is_featured' => 'boolean',
            'is_published' => 'boolean',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Project $project) {
            $base = ArabicText::slug((string) ($project->slug ?: $project->title)) ?: 'project';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($project->getKey())->exists()) {
                $slug = $base.'-'.$i++;
            }

            $project->slug = $slug;
        });

        static::saved(function (Project $project) {
            app(PageCache::class)->flush();
            Addresses::changed(
                $project->getOriginal('slug') !== null && $project->getOriginal('is_published') ? self::address((string) $project->getOriginal('slug')) : null,
                $project->is_published ? self::address($project->slug) : null,
            );
        });
        static::deleted(function (Project $project) {
            app(PageCache::class)->flush();
            Addresses::changed($project->is_published ? self::address($project->slug) : null, null);
        });
    }

    private static function address(string $slug): string
    {
        $plugin = app(\App\Plugins\PluginManager::class)->instance('qalam-portfolio');

        return '/'.($plugin ? $plugin->base() : 'portfolio').'/'.rawurlencode($slug);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Projects written in the given language (default: the current one). When there are
     * none in that language (e.g. a single-language portfolio) every project is kept.
     */
    public function scopeForLocale(Builder $query, ?string $locale = null): Builder
    {
        $locale ??= app()->getLocale();

        return static::query()->visible()->where('locale', $locale)->exists()
            ? $query->where('locale', $locale)
            : $query;
    }

    public static function categories(): array
    {
        return static::query()->visible()->forLocale()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all();
    }

    public function toCard(string $base): array
    {
        $disk = Storage::disk('uploads');

        return [
            'title' => $this->title,
            'url' => Locales::url('/'.$base.'/'.$this->slug, $this->locale ?: null),
            'category' => (string) $this->category,
            'client' => (string) $this->client,
            'year' => (string) $this->year,
            'summary' => (string) $this->summary,
            'cover' => $this->cover ? $disk->url($this->cover) : null,
            'featured' => $this->is_featured,
            'meta' => implode(' · ', array_filter([(string) $this->category, (string) $this->client, (string) $this->year])),
        ];
    }

    public function toPage(string $base): array
    {
        $disk = Storage::disk('uploads');

        return $this->toCard($base) + [
            'link' => filter_var($this->link, FILTER_VALIDATE_URL) ? $this->link : null,
            'body' => nl2br(e((string) $this->body)),
            'images' => collect((array) $this->images)->filter(fn ($p) => is_string($p) && $p !== '')->map(fn ($p) => $disk->url($p))->values()->all(),
            'locale' => $this->locale,
            'dir' => qalam_dir($this->locale),
        ];
    }
}
