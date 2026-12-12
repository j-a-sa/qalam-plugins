<?php

namespace QalamSections\Templates;

use App\Models\Post;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use QalamSections\Visual\Document;
use QalamSections\Visual\Preview;
use Symfony\Component\HttpFoundation\Response;

final class PreviewController
{
    public function __invoke(Request $request, string $key): Response
    {
        $request->attributes->set('qalam.no_cache', true);
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }

        abort_unless($user->can('pages.manage'), 403);
        abort_unless(Library::has($key), 404);

        $locale = Library::contentLocale($request->query('locale'));
        $content = Library::content($key, $locale);
        abort_if($content === null, 404);

        $post = new Post([
            'type' => Post::TYPE_PAGE,
            'locale' => $locale,
            'direction' => qalam_dir($locale),
            'title' => Library::name($key, $locale),
            'slug' => 'qalam-sections-template',
            'status' => Post::DRAFT,
            'noindex' => true,
        ]);

        return Preview::response($post, Document::from($content), false);
    }
}
