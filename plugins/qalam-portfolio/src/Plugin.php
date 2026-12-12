<?php

namespace QalamPortfolio;

use App\Core\Arabic\ArabicText;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use QalamPortfolio\Blocks\ProjectsBlock;
use QalamPortfolio\Filament\Resources\Projects\ProjectResource;
use QalamPortfolio\Http\PortfolioController;
use QalamPortfolio\Models\Project;

class Plugin extends BasePlugin
{
    public const PLACEHOLDER = '/<div[^>]*data-qalam-projects="(\d+)"[^>]*data-category="([^"]*)"[^>]*><\/div>/u';

    public function register(): void
    {
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/'.$this->base() || str_starts_with($path, '/'.$this->base().'/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? ($request && Locales::fromRequest($request) !== null && Locales::strip($request->path()) === '/'.$this->base() ? app(PortfolioController::class)->index() : null));

        Hooks::filter('sitemap.urls', function (array $urls) {
            $base = $this->base();
            $urls[] = ['loc' => Locales::url('/'.$base, Locales::default()), 'lastmod' => null];

            foreach (Project::query()->visible()->get(['slug', 'locale', 'updated_at']) as $project) {
                $urls[] = ['loc' => $project->toCard($base)['url'], 'lastmod' => $project->updated_at?->toAtomString()];
            }

            return $urls;
        });

        Hooks::filter('content.blocks', function (string $html) {
            if (! str_contains($html, 'data-qalam-projects=')) {
                return $html;
            }

            return (string) preg_replace_callback(self::PLACEHOLDER, fn (array $m) => $this->cards((int) $m[1], html_entity_decode($m[2])), $html);
        });
    }

    public function base(): string
    {
        return ArabicText::slug((string) $this->setting('base', 'portfolio')) ?: 'portfolio';
    }

    public function adminResources(): array
    {
        return [ProjectResource::class];
    }

    public function editorBlocks(): array
    {
        return [ProjectsBlock::class];
    }

    public function cards(int $limit, string $category): string
    {
        $base = $this->base();
        $projects = Project::query()->visible()->forLocale()
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id')
            ->limit(max(1, min(12, $limit)))
            ->get();

        if ($projects->isEmpty()) {
            return '';
        }

        $html = '<div class="qalam-projects" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:1rem;margin:1.5rem 0">';

        foreach ($projects as $project) {
            $card = $project->toCard($base);
            $image = $card['cover'] ? '<img src="'.e($card['cover']).'" alt="'.e($card['title']).'" loading="lazy" style="width:100%;aspect-ratio:4/3;object-fit:cover;display:block">' : '';
            $html .= '<a href="'.e($card['url']).'" style="display:block;text-decoration:none;color:inherit;border:1px solid var(--q-border,rgba(0,0,0,.08));border-radius:1rem;overflow:hidden;background:var(--q-surface,#fff)">'.$image.'<div style="padding:.9rem 1rem"><strong>'.e($card['title']).'</strong><div style="font-size:.82rem;opacity:.65">'.e($card['meta']).'</div></div></a>';
        }

        return $html.'</div><p><a href="'.e(Locales::url('/'.$base)).'">'.e(__('qalam-portfolio::messages.view_all')).'</a></p>';
    }

    public function sampleContent(array $items): array
    {
        $link = ['url' => '/'.$this->base(), 'labels' => ['ar' => 'أعمالنا', 'en' => 'Our work']];

        if ($items === [] || Project::query()->exists()) {
            return ['link' => $link];
        }

        $disk = \Illuminate\Support\Facades\Storage::disk('uploads');
        $count = 0;

        foreach ($items as $i => $item) {
            if (! is_array($item) || blank($item['title'] ?? null)) {
                continue;
            }

            $cover = 'portfolio/samples/'.($i + 1).'.jpg';

            try {
                $disk->makeDirectory('portfolio/samples');
                is_string($item['image_path'] ?? null) && is_file($item['image_path'])
                    ? copy($item['image_path'], $disk->path($cover))
                    : \App\Demo\CoverArt::render($disk->path($cover), $i + 11, 1200, 800);
            } catch (\Throwable) {
                $cover = null;
            }

            Project::query()->create([
                'title' => mb_substr((string) $item['title'], 0, 200),
                'locale' => $item['locale'] ?? 'ar',
                'category' => $item['category'] ?? null,
                'client' => $item['client'] ?? null,
                'year' => isset($item['year']) ? (string) $item['year'] : null,
                'cover' => $cover,
                'summary' => $item['summary'] ?? null,
                'body' => $item['body'] ?? null,
                'is_featured' => (bool) ($item['featured'] ?? false),
                'is_published' => true,
                'sort' => $i,
            ]);
            $count++;
        }

        return ['count' => $count, 'link' => $link];
    }
}
