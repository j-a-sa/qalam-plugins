<?php

namespace QalamKnowledgeBase\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Content\ContentRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Article extends Model
{
    public const RESERVED = ['search', 'c'];

    protected $table = 'qalam_kb_articles';

    protected $guarded = ['id'];

    protected $attributes = ['is_published' => true, 'views' => 0, 'helpful_yes' => 0, 'helpful_no' => 0];

    protected function casts(): array
    {
        return [
            'body' => 'array',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'sort' => 'integer',
            'views' => 'integer',
            'helpful_yes' => 'integer',
            'helpful_no' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::saving(function (Article $article) {
            $article->locale = filled($article->locale) ? $article->locale : null;
            $article->slug = self::uniqueSlug(static::class, (string) ($article->slug ?: $article->title), $article->id, 'article');

            if ($article->is_published && ! $article->published_at) {
                $article->published_at = now();
            }

            if ($article->isDirty(['title', 'summary', 'body']) || $article->search_text === null) {
                $renderer = app(ContentRenderer::class);
                $article->search_text = $renderer->searchText($article->title, $article->summary, $renderer->render($article->body));
            }
        });
    }

    public static function uniqueSlug(string $model, string $text, ?int $ignore, string $fallback): string
    {
        $base = ArabicText::slug((string) preg_replace('/[\p{P}\p{S}]+/u', ' ', $text), 120) ?: $fallback;

        if (in_array($base, self::RESERVED, true)) {
            $base .= '-1';
        }

        $slug = $base;
        $n = 2;

        while ($model::query()->where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function scopeVisibleIn(Builder $query, string $locale): Builder
    {
        return $query->published()
            ->where(fn ($q) => $q->whereNull('locale')->orWhere('locale', $locale))
            ->where(fn ($q) => $q->whereNull('category_id')->orWhereHas('category', fn ($c) => $c->forLocale($locale)));
    }

    public function html(): string
    {
        return app(ContentRenderer::class)->render($this->body);
    }

    public function votes(): int
    {
        return (int) $this->helpful_yes + (int) $this->helpful_no;
    }

    public function helpfulPercent(): ?int
    {
        return $this->votes() > 0 ? (int) round($this->helpful_yes / $this->votes() * 100) : null;
    }
}
