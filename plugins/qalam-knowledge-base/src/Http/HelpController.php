<?php

namespace QalamKnowledgeBase\Http;

use App\Core\Security\AntiBot;
use App\Http\Controllers\FrontendController;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use QalamKnowledgeBase\KnowledgeBase;
use QalamKnowledgeBase\Models\Article;
use QalamKnowledgeBase\Models\Category;
use Symfony\Component\HttpFoundation\Response;

class HelpController
{
    public function index(): Response
    {
        $locale = FrontendController::bootLocale();
        $title = KnowledgeBase::title($locale);

        return $this->page($title, 'home', [
            'title' => $title,
            'intro' => KnowledgeBase::intro($locale),
            'categories' => KnowledgeBase::categories($locale),
            'popular' => KnowledgeBase::popular($locale),
        ], KnowledgeBase::PATH);
    }

    public function search(Request $request): Response
    {
        $locale = FrontendController::bootLocale();
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 200);
        $results = KnowledgeBase::search($query, $locale);
        $title = $query === '' ? __('qalam-knowledge-base::messages.search') : __('qalam-knowledge-base::messages.results_for', ['query' => $query]);
        $request->attributes->set('qalam.no_cache', true);

        $response = $this->page($title, 'search', ['title' => $title, 'query' => $query, 'results' => $results], KnowledgeBase::PATH.'/search');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    public function category(string $category): Response
    {
        $locale = FrontendController::bootLocale();
        $item = Category::query()->forLocale($locale)->where('slug', $category)->first();

        if (! $item) {
            return app(FrontendController::class)->notFound();
        }

        $articles = $item->articles()->visibleIn($locale)->orderBy('sort')->orderBy('title')->get(['id', 'title', 'slug', 'summary', 'locale']);

        if ($articles->isEmpty()) {
            return app(FrontendController::class)->notFound();
        }

        return $this->page($item->name, 'category', ['category' => $item, 'articles' => $articles], KnowledgeBase::PATH.'/c/'.rawurlencode($item->slug));
    }

    public function article(Request $request, string $article): Response
    {
        $locale = FrontendController::bootLocale();
        $item = Article::query()->visibleIn($locale)->with('category')->where('slug', $article)->first();

        if (! $item) {
            return app(FrontendController::class)->notFound();
        }

        Article::query()->whereKey($item->id)->toBase()->increment('views');

        $related = Article::query()->visibleIn($locale)->whereKeyNot($item->id)
            ->when($item->category_id, fn ($q) => $q->where('category_id', $item->category_id), fn ($q) => $q->whereNull('category_id'))
            ->orderBy('sort')->orderByDesc('views')->limit(5)->get(['id', 'title', 'slug', 'locale']);

        return $this->page($item->title, 'article', [
            'article' => $item,
            'html' => $item->html(),
            'related' => $related,
            'voted' => $request->query('voted') === '1',
            'vote' => route('qalam-knowledge-base.vote', $item->id),
            'token' => AntiBot::token(),
            'comments' => (bool) KnowledgeBase::setting('comments', true),
            'support' => KnowledgeBase::supportUrl($locale),
        ], KnowledgeBase::PATH.'/'.rawurlencode($item->slug), $item->summary);
    }

    public function vote(Request $request, int $article): RedirectResponse
    {
        $locale = (string) $request->input('_locale');
        $locale = Locales::exists($locale) ? $locale : Locales::default();
        app()->setLocale($locale);
        $item = Article::query()->visibleIn($locale)->findOrFail($article);
        $url = KnowledgeBase::url($item, $locale);

        if ($request->has('helpful') && AntiBot::passes($request, 1)) {
            KnowledgeBase::vote($item, $request->boolean('helpful'), $request->input('comment'), $request->ip(), $locale);
        }

        return redirect()->to($url.'?voted=1#qkb-feedback');
    }

    public function suggest(Request $request): JsonResponse
    {
        $locale = (string) $request->query('locale');
        $locale = Locales::exists($locale) ? $locale : Locales::default();
        $results = KnowledgeBase::search((string) $request->query('q', ''), $locale, 5);

        return response()->json($results->map(fn (Article $a) => [
            'title' => $a->title,
            'summary' => (string) $a->summary,
            'url' => KnowledgeBase::url($a, $locale),
        ])->values())->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    private function page(string $title, string $view, array $data, string $path, ?string $description = null): Response
    {
        $locale = app()->getLocale();
        $seo = ['title' => $title, 'canonical' => Locales::url($path, $locale)];

        if (filled($description)) {
            $seo['description'] = $description;
        }

        return app(ThemeRenderer::class)->render(['@qalam-knowledge-base/page'], [
            'help' => [
                'title' => $title,
                'html' => view('qalam-knowledge-base::'.$view, $data + ['locale' => $locale])->render(),
            ],
            'seo' => $seo,
        ]);
    }
}
