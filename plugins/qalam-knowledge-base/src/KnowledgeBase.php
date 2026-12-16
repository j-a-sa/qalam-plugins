<?php

namespace QalamKnowledgeBase;

use App\Core\Arabic\ArabicText;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Support\Collection;
use QalamKnowledgeBase\Models\Article;
use QalamKnowledgeBase\Models\Category;
use QalamKnowledgeBase\Models\Feedback;

final class KnowledgeBase
{
    public const PATH = '/help';

    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-knowledge-base');
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return self::plugin()?->setting($key, $default) ?? $default;
    }

    public static function canManage(): bool
    {
        return (bool) auth()->user()?->can('pages.manage');
    }

    public static function helpdesk(): bool
    {
        return app(PluginManager::class)->isActive('qalam-helpdesk');
    }

    public static function title(string $locale): string
    {
        return trim((string) self::setting('title_'.$locale)) ?: __('qalam-knowledge-base::messages.title');
    }

    public static function intro(string $locale): string
    {
        return trim((string) self::setting('intro_'.$locale));
    }

    public static function home(?string $locale = null): string
    {
        return Locales::url(self::PATH, $locale);
    }

    public static function url(Article $article, ?string $locale = null): string
    {
        return Locales::url(self::PATH.'/'.rawurlencode($article->slug), $locale ?? $article->locale);
    }

    public static function categoryUrl(Category $category, ?string $locale = null): string
    {
        return Locales::url(self::PATH.'/c/'.rawurlencode($category->slug), $locale ?? $category->locale);
    }

    public static function searchUrl(?string $locale = null): string
    {
        return Locales::url(self::PATH.'/search', $locale);
    }

    public static function supportUrl(string $locale): ?string
    {
        return self::helpdesk() ? Locales::url('/support', $locale) : null;
    }

    public static function categories(string $locale): Collection
    {
        return Category::query()->forLocale($locale)
            ->withCount(['articles' => fn ($q) => $q->visibleIn($locale)])
            ->orderBy('sort')->orderBy('name')->get()
            ->filter(fn (Category $c) => $c->articles_count > 0)->values();
    }

    public static function popular(string $locale, int $limit = 6): Collection
    {
        return Article::query()->visibleIn($locale)->orderByDesc('views')->orderBy('sort')->limit($limit)->get(['id', 'title', 'slug', 'summary', 'locale']);
    }

    public static function terms(string $query): array
    {
        $terms = array_filter(explode(' ', ArabicText::normalize(mb_substr($query, 0, 200))), fn ($t) => mb_strlen($t) >= 2);

        return array_slice(array_values(array_unique($terms)), 0, 6);
    }

    public static function search(string $query, string $locale, int $limit = 20): Collection
    {
        $terms = self::terms($query);

        if ($terms === []) {
            return collect();
        }

        $builder = Article::query()->visibleIn($locale);

        foreach ($terms as $term) {
            $builder->where('search_text', 'like', '%'.$term.'%');
        }

        return $builder->orderByDesc('views')->limit($limit * 3)->get(['id', 'title', 'slug', 'summary', 'locale', 'views', 'category_id'])
            ->sortByDesc(function (Article $a) use ($terms) {
                $title = ArabicText::normalize((string) $a->title);

                return collect($terms)->filter(fn ($t) => str_contains($title, $t))->count() * 100000 + $a->views;
            })
            ->take($limit)->values();
    }

    public static function vote(Article $article, bool $helpful, ?string $comment, ?string $ip, string $locale): bool
    {
        $fingerprint = hash_hmac('sha256', ((string) $ip).'|'.$article->id.'|'.now()->toDateString(), (string) config('app.key'));

        if (Feedback::query()->where('article_id', $article->id)->where('fingerprint', $fingerprint)->exists()) {
            return false;
        }

        $comment = trim(strip_tags((string) $comment));

        Feedback::query()->create([
            'article_id' => $article->id,
            'helpful' => $helpful,
            'comment' => $comment !== '' && (bool) self::setting('comments', true) ? mb_substr($comment, 0, 1000) : null,
            'locale' => $locale,
            'fingerprint' => $fingerprint,
        ]);

        Article::query()->whereKey($article->id)->toBase()->increment($helpful ? 'helpful_yes' : 'helpful_no');

        return true;
    }

    public static function sitemap(): array
    {
        $urls = [];
        $locales = Locales::enabled();
        $entry = function (string $path, ?string $only, $lastmod) use (&$urls, $locales) {
            $codes = $only !== null ? [$only] : $locales;
            $alternates = [];

            foreach ($codes as $code) {
                $alternates[$code] = Locales::url($path, $code);
            }

            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'lastmod' => $lastmod, 'alternates' => $only !== null ? [] : $alternates];
            }
        };

        $entry(self::PATH, null, Article::query()->published()->max('updated_at'));

        foreach (Category::query()->get() as $category) {
            $entry(self::PATH.'/c/'.rawurlencode($category->slug), $category->locale, $category->updated_at);
        }

        foreach (Article::query()->published()->get(['id', 'slug', 'locale', 'updated_at', 'category_id']) as $article) {
            $entry(self::PATH.'/'.rawurlencode($article->slug), $article->locale, $article->updated_at);
        }

        return $urls;
    }
}
