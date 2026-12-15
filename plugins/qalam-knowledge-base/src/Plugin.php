<?php

namespace QalamKnowledgeBase;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use QalamKnowledgeBase\Filament\Resources\Articles\ArticleResource;
use QalamKnowledgeBase\Filament\Resources\Categories\CategoryResource;
use QalamKnowledgeBase\Http\HelpController;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === KnowledgeBase::PATH || str_starts_with($path, KnowledgeBase::PATH.'/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $this->notFound($request));
        Hooks::filter('sitemap.urls', fn (array $urls) => array_merge($urls, KnowledgeBase::sitemap()));
        Hooks::filter('robots.lines', fn ($lines) => array_merge((array) $lines, ['Disallow: '.KnowledgeBase::PATH.'/search']));
        Hooks::filter('qalam-helpdesk.before_form', function ($html, $locale = null) {
            if (! (bool) KnowledgeBase::setting('helpdesk_suggest', true)) {
                return $html;
            }

            try {
                $locale = is_string($locale) && Locales::exists($locale) ? $locale : app()->getLocale();
                $popular = KnowledgeBase::popular($locale, 5);

                if ($popular->isEmpty()) {
                    return $html;
                }

                return (string) $html.view('qalam-knowledge-base::suggest', [
                    'popular' => $popular,
                    'locale' => $locale,
                    'search' => KnowledgeBase::searchUrl($locale),
                    'suggest' => route('qalam-knowledge-base.suggest'),
                ])->render();
            } catch (Throwable $e) {
                report($e);

                return $html;
            }
        });
    }

    public function adminResources(): array
    {
        return [ArticleResource::class, CategoryResource::class];
    }

    private function notFound($request): mixed
    {
        if (! $request || Locales::fromRequest($request) === null) {
            return null;
        }

        $path = Locales::strip($request->path());
        $controller = app(HelpController::class);

        return match (true) {
            $path === KnowledgeBase::PATH => $controller->index(),
            $path === KnowledgeBase::PATH.'/search' => $controller->search($request),
            (bool) preg_match('#^/help/c/([^/]+)$#u', $path, $m) => $controller->category(rawurldecode($m[1])),
            (bool) preg_match('#^/help/([^/]+)$#u', $path, $m) => $controller->article($request, rawurldecode($m[1])),
            default => null,
        };
    }
}
