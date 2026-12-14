<?php

namespace QalamBranches;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use QalamBranches\Blocks\BranchesBlock;
use QalamBranches\Filament\Resources\Branches\BranchResource;
use QalamBranches\Http\BranchController;
use QalamBranches\Models\Branch;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/branches' || str_starts_with($path, '/branches/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $this->notFound($request));
        Hooks::filter('content.blocks', fn (string $html) => $this->expand($html), 25);
        Hooks::filter('sitemap.urls', fn (array $urls) => array_merge($urls, self::sitemap()));
    }

    public function adminResources(): array
    {
        return [BranchResource::class];
    }

    public function editorBlocks(): array
    {
        return [BranchesBlock::class];
    }

    private function notFound($request): mixed
    {
        if (! $request || Locales::fromRequest($request) === null) {
            return null;
        }

        $path = Locales::strip($request->path());

        if ($path === '/branches') {
            return app(BranchController::class)->index($request);
        }

        if (preg_match('~^/branches/([^/]+)$~u', $path, $m)) {
            return Branch::query()->active()->where('slug', rawurldecode($m[1]))->exists() ? app(BranchController::class)->show(rawurldecode($m[1])) : null;
        }

        return null;
    }

    public static function sitemap(): array
    {
        $branches = Branch::query()->active()->get(['slug', 'updated_at']);

        if ($branches->isEmpty()) {
            return [];
        }

        return self::inEveryLanguage(array_merge(
            [[fn (string $locale) => Locales::url('/branches', $locale), $branches->max('updated_at')]],
            $branches->map(fn (Branch $b) => [fn (string $locale) => $b->url($locale), $b->updated_at])->all(),
        ));
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-branches=')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-branches="([^"]*)"[^>]*></div>~u', function (array $m) {
            $city = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $branches = Branch::ordered(Branch::query()->active()->when($city !== '', fn ($q) => $q->where('city', $city)))->limit(50)->get();

            return $branches->isEmpty() ? '' : view('qalam-branches::cards', ['branches' => $branches->map(fn (Branch $b) => $b->toCard())->all(), 'all' => Locales::url('/branches'), 'embedded' => true])->render();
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
