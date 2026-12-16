<?php

namespace QalamKnowledgeBase\Models;

use App\Core\Arabic\ArabicText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'qalam_kb_categories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::saving(function (Category $category) {
            $category->locale = filled($category->locale) ? $category->locale : null;
            $category->slug = Article::uniqueSlug(static::class, (string) ($category->slug ?: $category->name), $category->id, 'category');
        });
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function scopeForLocale(Builder $query, string $locale): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('locale')->orWhere('locale', $locale));
    }
}
