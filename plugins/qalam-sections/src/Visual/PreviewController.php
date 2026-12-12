<?php

namespace QalamSections\Visual;

use App\Models\Post;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The visual editor's frame: the post as visitors see it, from the editor's unsaved document. Only
 * for users who may edit the post (the same policy as the editor); never cached, never indexed and
 * only framed by the site itself.
 */
final class PreviewController
{
    public function __invoke(Request $request, string $post): Response
    {
        $request->attributes->set('qalam.no_cache', true);
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }

        $record = ctype_digit($post) ? Post::query()->find((int) $post) : null;

        abort_if($record === null, 404);
        abort_unless($user->can('update', $record), 403);

        try {
            $document = Document::from(Drafts::get((int) $user->getAuthIdentifier(), (int) $record->getKey(), $request->query('draft')) ?? $record->content);
        } catch (InvalidArgumentException) {
            abort(422);
        }

        return Preview::response($record, $document);
    }
}
