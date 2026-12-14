<?php

namespace QalamPodcast;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use QalamPodcast\Blocks\PodcastBlock;
use QalamPodcast\Filament\Resources\Episodes\EpisodeResource;
use QalamPodcast\Http\PodcastController;
use QalamPodcast\Models\Episode;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/podcast' || str_starts_with($path, '/podcast/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $this->notFound($request));
        Hooks::filter('content.blocks', fn (string $html) => $this->expand($html), 25);
        Hooks::filter('sitemap.urls', fn (array $urls) => array_merge($urls, self::sitemap()));
        Hooks::filter('head.tags', fn ($tags, $seo = []) => $this->feedLink((string) $tags));
    }

    public function adminResources(): array
    {
        return [EpisodeResource::class];
    }

    public function editorBlocks(): array
    {
        return [PodcastBlock::class];
    }

    private function feedLink(string $tags): string
    {
        $path = Locales::strip('/'.ltrim(request()->path(), '/'));

        if ($path !== '/podcast' && ! str_starts_with($path, '/podcast/')) {
            return $tags;
        }

        return $tags."\n".'<link rel="alternate" type="application/rss+xml" title="'.e(Show::get()['title']).'" href="'.e(route('qalam-podcast.feed')).'">';
    }

    private function notFound($request): mixed
    {
        if (! $request || Locales::fromRequest($request) === null) {
            return null;
        }

        $path = Locales::strip($request->path());

        if ($path === '/podcast') {
            return app(PodcastController::class)->index($request);
        }

        if (preg_match('~^/podcast/([^/]+)$~u', $path, $m)) {
            return Episode::query()->published()->where('slug', rawurldecode($m[1]))->exists() ? app(PodcastController::class)->show(rawurldecode($m[1])) : null;
        }

        return null;
    }

    public static function sitemap(): array
    {
        $episodes = Episode::query()->published()->get(['slug', 'updated_at']);

        if ($episodes->isEmpty()) {
            return [];
        }

        return self::inEveryLanguage(array_merge(
            [[fn (string $locale) => Locales::url('/podcast', $locale), $episodes->max('updated_at')]],
            $episodes->map(fn (Episode $e) => [fn (string $locale) => $e->url($locale), $e->updated_at])->all(),
        ));
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-podcast=')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-podcast="([^"]*)"[^>]*></div>~u', function (array $m) {
            $slug = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $query = Episode::query()->published();
            $episode = $slug === '' || $slug === 'latest' ? Episode::ordered($query)->first() : $query->where('slug', $slug)->first();

            return $episode ? view('qalam-podcast::player', ['episode' => $episode->toCard(), 'embedded' => true])->render() : '';
        }, $html);
    }

    private static function inEveryLanguage(array $entries): array
    {
        $urls = [];

        foreach ($entries as [$address, $lastmod]) {
            $alternates = [];

            foreach (Locales::enabled() as $locale) {
                $alternates[$locale] = $address($locale);
            }

            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'lastmod' => $lastmod, 'alternates' => $alternates];
            }
        }

        return $urls;
    }
}
