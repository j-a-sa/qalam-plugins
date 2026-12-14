<?php

namespace QalamPodcast\Http;

use App\Http\Controllers\FrontendController;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use QalamPodcast\Models\Episode;
use QalamPodcast\Show;
use Symfony\Component\HttpFoundation\Response;
use XMLWriter;

class PodcastController
{
    public const ITUNES = 'http://www.itunes.com/dtds/podcast-1.0.dtd';

    public function index(Request $request): Response
    {
        $locale = FrontendController::bootLocale();
        $show = Show::get();
        $episodes = Episode::ordered(Episode::query()->published())->paginate($show['per_page'])->withPath(Locales::url('/podcast', $locale));

        return app(ThemeRenderer::class)->render(['@qalam-podcast/index'], [
            'podcast' => [
                'title' => $show['title'],
                'html' => view('qalam-podcast::list', [
                    'show' => $show,
                    'episodes' => collect($episodes->items())->map(fn (Episode $e) => $e->toCard())->all(),
                    'links' => $episodes->hasPages() ? $episodes->links()->toHtml() : '',
                    'feed' => route('qalam-podcast.feed'),
                ])->render(),
            ],
            'seo' => ['title' => $show['title'], 'description' => Str::limit($show['description'], 160), 'canonical' => $episodes->currentPage() > 1 ? $episodes->url($episodes->currentPage()) : Locales::url('/podcast', $locale), 'image' => $show['cover']],
        ]);
    }

    public function show(string $slug): Response
    {
        $locale = FrontendController::bootLocale();
        $episode = Episode::query()->published()->where('slug', $slug)->first();
        abort_unless($episode, 404);
        $show = Show::get();

        return app(ThemeRenderer::class)->render(['@qalam-podcast/show'], [
            'podcast' => [
                'title' => $episode->title,
                'html' => view('qalam-podcast::episode', [
                    'show' => $show,
                    'episode' => $episode->toCard() + ['notes' => $episode->notesHtml()],
                    'schema' => json_encode($episode->schema($show), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
                    'back' => Locales::url('/podcast', $locale),
                    'feed' => route('qalam-podcast.feed'),
                ])->render(),
            ],
            'seo' => ['title' => $episode->title, 'description' => Str::limit((string) ($episode->summary ?: qalam_plain_text($episode->notesHtml())), 160), 'canonical' => $episode->url($locale), 'image' => $episode->imageUrl() ?: $show['cover'], 'type' => 'article'],
        ]);
    }

    public function feed(): Response
    {
        $show = Show::get();
        app()->setLocale($show['language']);
        $episodes = Episode::ordered(Episode::query()->published())->limit(500)->get()->filter(fn (Episode $e) => $e->audioUrl() !== null);
        $home = Locales::url('/podcast', $show['language']);
        $x = new XMLWriter;
        $x->openMemory();
        $x->startDocument('1.0', 'UTF-8');
        $x->startElement('rss');
        $x->writeAttribute('version', '2.0');
        $x->writeAttribute('xmlns:itunes', self::ITUNES);
        $x->writeAttribute('xmlns:content', 'http://purl.org/rss/1.0/modules/content/');
        $x->writeAttribute('xmlns:atom', 'http://www.w3.org/2005/Atom');
        $x->startElement('channel');
        $x->writeElement('title', $show['title']);
        $x->writeElement('link', $home);
        $x->startElement('atom:link');
        $x->writeAttribute('href', route('qalam-podcast.feed'));
        $x->writeAttribute('rel', 'self');
        $x->writeAttribute('type', 'application/rss+xml');
        $x->endElement();
        $x->writeElement('language', $show['language']);
        $x->writeElement('description', $show['description']);
        $x->writeElement('itunes:summary', $show['description']);
        $x->writeElement('itunes:author', $show['author']);
        $x->writeElement('itunes:type', $show['type']);
        $x->writeElement('itunes:explicit', $show['explicit'] ? 'true' : 'false');

        if ($show['copyright'] !== '') {
            $x->writeElement('copyright', $show['copyright']);
        }

        $x->startElement('itunes:owner');
        $x->writeElement('itunes:name', $show['author']);

        if ($show['owner_email']) {
            $x->writeElement('itunes:email', $show['owner_email']);
        }

        $x->endElement();

        if ($show['cover']) {
            $x->startElement('itunes:image');
            $x->writeAttribute('href', $show['cover']);
            $x->endElement();
            $x->startElement('image');
            $x->writeElement('url', $show['cover']);
            $x->writeElement('title', $show['title']);
            $x->writeElement('link', $home);
            $x->endElement();
        }

        [$main, $sub] = array_pad(explode(' > ', $show['category'], 2), 2, null);
        $x->startElement('itunes:category');
        $x->writeAttribute('text', $main);

        if ($sub) {
            $x->startElement('itunes:category');
            $x->writeAttribute('text', $sub);
            $x->endElement();
        }

        $x->endElement();

        if ($episodes->isNotEmpty()) {
            $x->writeElement('lastBuildDate', $episodes->max('updated_at')->toRssString());
        }

        foreach ($episodes as $episode) {
            $notes = $episode->notesHtml();
            $x->startElement('item');
            $x->writeElement('title', $episode->title);
            $x->writeElement('itunes:title', $episode->title);
            $x->writeElement('link', $episode->url($show['language']));
            $x->startElement('guid');
            $x->writeAttribute('isPermaLink', 'false');
            $x->text($episode->guid);
            $x->endElement();
            $x->writeElement('pubDate', $episode->published_at->toRssString());
            $x->startElement('description');
            $x->writeCdata(str_replace(']]>', ']]&gt;', $notes !== '' ? $notes : e((string) $episode->summary)));
            $x->endElement();

            if ($episode->summary) {
                $x->writeElement('itunes:summary', $episode->summary);
            }

            $x->startElement('enclosure');
            $x->writeAttribute('url', $episode->audioUrl());
            $x->writeAttribute('length', (string) max(0, $episode->audio_bytes));
            $x->writeAttribute('type', $episode->audio_type);
            $x->endElement();

            if ($episode->duration > 0) {
                $x->writeElement('itunes:duration', (string) $episode->duration);
            }

            if ($episode->season) {
                $x->writeElement('itunes:season', (string) $episode->season);
            }

            if ($episode->number) {
                $x->writeElement('itunes:episode', (string) $episode->number);
            }

            $x->writeElement('itunes:episodeType', $episode->episode_type);
            $x->writeElement('itunes:explicit', $episode->explicit ? 'true' : 'false');

            if ($episode->imageUrl()) {
                $x->startElement('itunes:image');
                $x->writeAttribute('href', $episode->imageUrl());
                $x->endElement();
            }

            $x->endElement();
        }

        $x->endElement();
        $x->endElement();
        $x->endDocument();

        return response($x->outputMemory(), 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }
}
