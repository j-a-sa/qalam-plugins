<?php

namespace QalamSections\Visual;

use App\Core\Content\ContentRenderer;
use App\Core\Content\CustomCode;
use App\Http\Controllers\FrontendController;
use App\Models\Post;
use App\Themes\Reading;
use App\Themes\ThemeRenderer;
use App\Themes\ViewData;
use Illuminate\Http\Response;

/**
 * Renders a post or page with the active theme, exactly as visitors see it, but from an unsaved
 * document. Each top-level node is rendered on its own between two comments (kept by the HTML
 * minifier), so the frame script knows which elements belong to which node without changing the
 * page's markup or layout.
 */
final class Preview
{
    public const START = 'qalam:visual-start';

    public const END = 'qalam:visual-end';

    public static function html(Document $document): string
    {
        $renderer = app(ContentRenderer::class);
        $html = '';

        foreach ($document->nodes() as $index => $node) {
            $html .= '<!--'.self::START.' '.$index.'-->'.$renderer->render(['type' => 'doc', 'content' => [$node]]).'<!--'.self::END.' '.$index.'-->';
        }

        return $html;
    }

    public static function response(Post $post, Document $document, bool $selectable = true): Response
    {
        request()->attributes->set('qalam.no_cache', true);
        app()->setLocale($post->locale);

        $copy = clone $post;
        $copy->setAttribute('content', $document->toArray());
        $copy->setAttribute('content_html', self::html($document));
        CustomCode::forPage($copy);

        $seo = array_replace(FrontendController::seoFor($copy), ['noindex' => true]);

        if ($copy->type === Post::TYPE_PAGE) {
            $front = Reading::isFrontPage($copy);
            $children = $copy->children()->published()->orderBy('menu_order')->with(['author', 'featuredMedia'])->get();
            $data = ViewData::post($copy);
            $response = app(ThemeRenderer::class)->render(
                array_filter([$front ? 'front-page' : null, $copy->template ? 'page-'.$copy->template : null, 'page-'.$copy->slug, 'page', 'index']),
                [
                    'is_page' => true,
                    'is_front_page' => $front,
                    'post' => $data,
                    'page' => $data,
                    'children' => $children->map(fn (Post $child) => ViewData::post($child, false))->all(),
                    'seo' => $seo,
                ],
            );
        } else {
            $copy->loadMissing(['author', 'categories', 'tags', 'featuredMedia', 'ogImage']);
            $response = app(ThemeRenderer::class)->render(['single-'.$copy->slug, 'single', 'index'], [
                'is_single' => true,
                'post' => ViewData::post($copy),
                'related' => [],
                'seo' => $seo,
            ]);
        }

        if ($selectable) {
            $html = (string) $response->getContent();
            $script = view('qalam-sections::visual.frame')->render();
            $at = strripos($html, '</body>');
            $response->setContent($at === false ? $html.$script : substr_replace($html, $script, $at, 0));
        }

        return self::secure($response);
    }

    public static function secure(Response $response): Response
    {
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
