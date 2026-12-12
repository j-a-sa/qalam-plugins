<?php

namespace QalamPortfolio\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\PluginManager;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use QalamPortfolio\Models\Project;
use Symfony\Component\HttpFoundation\Response;

class PortfolioController
{
    public function index(): Response
    {
        $locale = FrontendController::bootLocale();
        $plugin = app(PluginManager::class)->instance('qalam-portfolio');
        $base = $plugin->base();
        $projects = Project::query()->visible()->forLocale($locale)->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id')->get();
        $title = (string) $plugin->setting('title_'.$locale) ?: __('qalam-portfolio::messages.title');

        return app(ThemeRenderer::class)->render(['@qalam-portfolio/index'], [
            'portfolio' => [
                'title' => $title,
                'intro' => (string) $plugin->setting('intro_'.$locale),
                'columns' => max(2, min(4, (int) $plugin->setting('columns', 3))),
                'categories' => Project::categories(),
                'projects' => $projects->map(fn (Project $p) => $p->toCard($base))->all(),
                'all' => __('qalam-portfolio::messages.all'),
                'empty' => __('qalam-portfolio::messages.empty'),
            ],
            'seo' => ['title' => $title, 'description' => (string) $plugin->setting('intro_'.$locale) ?: null, 'canonical' => Locales::url('/'.$base, $locale)],
        ]);
    }

    public function show(string $slug): Response
    {
        FrontendController::bootLocale();
        $plugin = app(PluginManager::class)->instance('qalam-portfolio');
        $base = $plugin->base();
        $project = Project::query()->visible()->where('slug', $slug)->first();

        if (! $project) {
            return app(FrontendController::class)->notFound();
        }

        $page = $project->toPage($base);

        return app(ThemeRenderer::class)->render(['@qalam-portfolio/project'], [
            'project' => $page,
            // Reuse qalam-gallery's lightbox when it is installed; otherwise images are plain links.
            'lightbox' => $page['images'] !== [] && app(PluginManager::class)->isActive('qalam-gallery') && method_exists(\QalamGallery\Renderer::class, 'lightbox')
                ? \QalamGallery\Renderer::lightbox()
                : null,
            'labels' => [
                'client' => __('qalam-portfolio::messages.client'),
                'year' => __('qalam-portfolio::messages.year'),
                'category' => __('qalam-portfolio::messages.category'),
                'visit' => __('qalam-portfolio::messages.visit'),
                'back' => __('qalam-portfolio::messages.back'),
                'back_url' => Locales::url('/'.$base),
            ],
            'seo' => ['title' => $project->title, 'description' => $project->summary, 'image' => $page['cover'], 'canonical' => $page['url'], 'locale' => $project->locale],
        ]);
    }
}
