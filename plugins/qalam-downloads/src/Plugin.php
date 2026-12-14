<?php

namespace QalamDownloads;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use QalamDownloads\Blocks\DownloadBlock;
use QalamDownloads\Filament\Resources\Files\FileResource;
use QalamDownloads\Http\DownloadController;
use QalamDownloads\Models\File;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/downloads' || str_starts_with($path, '/download/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? ($request && $this->setting('page', true) && Locales::fromRequest($request) !== null && Locales::strip($request->path()) === '/downloads' ? app(DownloadController::class)->index() : null));
        Hooks::filter('content.blocks', fn (string $html) => $this->expand($html), 25);
        Hooks::filter('sitemap.urls', fn (array $urls) => $this->setting('page', true) ? array_merge($urls, self::inEveryLanguage([[fn (string $locale) => Locales::url('/downloads', $locale), File::query()->max('updated_at')]])) : $urls);
    }

    public function adminResources(): array
    {
        return [FileResource::class];
    }

    public function editorBlocks(): array
    {
        return [DownloadBlock::class];
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-downloads')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-downloads="(cat|file):([^"]+)"[^>]*></div>~u', function (array $m) {
            $value = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $files = File::query()->available()
                ->when($m[1] === 'file', fn ($q) => $q->whereKey((int) $value), fn ($q) => $q->where('category', $value))
                ->orderBy('sort')->orderByDesc('id')->get();

            return $files->isEmpty() ? '' : view('qalam-downloads::list', ['files' => $files->map(fn (File $f) => $f->toCard())->all()])->render();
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
