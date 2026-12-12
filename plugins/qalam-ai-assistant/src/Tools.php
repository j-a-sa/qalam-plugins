<?php

namespace QalamAiAssistant;

use App\Models\Media;
use App\Models\Post;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class Tools
{
    public static function language(string $locale): string
    {
        return (string) (config('qalam.locales.'.$locale.'.name') ?? $locale);
    }

    public static function document(string $html): array
    {
        return RichContentRenderer::make($html)->toArray();
    }

    public static function draft(string $topic, string $points, string $locale, string $length, ?int $authorId): Post
    {
        $words = ['short' => 400, 'medium' => 800, 'long' => 1400][$length] ?? 800;
        $data = Ai::json(
            'You are an expert editor writing web articles for a Saudi/Arab audience. Write in '.self::language($locale).'. Use HTML with <h2>, <h3>, <p>, <ul>, <ol>, <strong> only. Do not invent statistics, quotes or sources.',
            "Write an article of about {$words} words.\nTopic: {$topic}\n".($points !== '' ? "Points to cover:\n{$points}\n" : '').'Return JSON: {"title": "...", "excerpt": "one sentence", "html": "...", "meta_title": "max 60 chars", "meta_description": "max 155 chars"}',
            6000,
        );

        $html = Ai::html((string) ($data['html'] ?? ''));

        if ($html === '' || blank($data['title'] ?? null)) {
            throw new RuntimeException(__('qalam-ai-assistant::messages.bad_reply'));
        }

        return Post::query()->create([
            'type' => Post::TYPE_POST,
            'locale' => $locale,
            'title' => Str::limit(trim((string) $data['title']), 250, ''),
            'excerpt' => Str::limit(trim((string) ($data['excerpt'] ?? '')), 300, '') ?: null,
            'content' => self::document($html),
            'meta_title' => Str::limit(trim((string) ($data['meta_title'] ?? '')), 70, '') ?: null,
            'meta_description' => Str::limit(trim((string) ($data['meta_description'] ?? '')), 170, '') ?: null,
            'status' => Post::DRAFT,
            'author_id' => $authorId,
        ]);
    }

    public static function seo(Post $post): array
    {
        $data = Ai::json(
            'You write search snippets in '.self::language($post->locale).'. The title must be under 60 characters and the description between 120 and 155 characters, accurate to the content, no clickbait.',
            "Title: {$post->title}\n\nContent:\n".self::text($post, 6000)."\n\nReturn JSON: {\"meta_title\": \"...\", \"meta_description\": \"...\"}",
            600,
        );

        return [
            'meta_title' => Str::limit(trim((string) ($data['meta_title'] ?? '')), 70, ''),
            'meta_description' => Str::limit(trim((string) ($data['meta_description'] ?? '')), 170, ''),
        ];
    }

    public static function excerpt(Post $post): string
    {
        return Str::limit(trim(Ai::ask(
            'Summarize web articles in '.self::language($post->locale).' in one or two plain sentences (max 300 characters). Output only the summary.',
            "Title: {$post->title}\n\n".self::text($post, 6000),
            400,
        )), 300, '');
    }

    private const TEXT_NODES = ['doc', 'paragraph', 'heading', 'text', 'bulletList', 'orderedList', 'listItem', 'blockquote', 'hardBreak', 'horizontalRule',
        'table', 'tableRow', 'tableCell', 'tableHeader', 'bold', 'italic', 'strike', 'underline', 'link', 'code', 'subscript', 'superscript', 'highlight', 'textStyle'];

    /** Proofreading and translating go through HTML that keeps text formatting only: a post with images, embeds or blocks would lose them. */
    public static function rewritable(Post $post): bool
    {
        preg_match_all('/"type":"([A-Za-z]+)"/', (string) json_encode($post->content), $types);

        return array_diff(array_unique($types[1]), self::TEXT_NODES) === [];
    }

    public static function proofread(Post $post): string
    {
        $html = Ai::html(Ai::ask(
            'You are a meticulous '.self::language($post->locale).' copy editor. Fix spelling, grammar, punctuation (including Arabic punctuation and hamza usage) and awkward phrasing. Keep the meaning, structure, headings, links and length. Return only the corrected HTML.',
            (string) $post->content_html,
            8000,
        ));

        if ($html === '') {
            throw new RuntimeException(__('qalam-ai-assistant::messages.bad_reply'));
        }

        return $html;
    }

    public static function translate(Post $post, string $locale, ?int $authorId): Post
    {
        $data = Ai::json(
            'You are a professional translator. Translate from '.self::language($post->locale).' to '.self::language($locale).' naturally for native readers, keeping HTML structure, headings and links unchanged.',
            "Title: {$post->title}\nExcerpt: {$post->excerpt}\n\nHTML:\n{$post->content_html}\n\nReturn JSON: {\"title\": \"...\", \"excerpt\": \"...\", \"html\": \"...\"}",
            8000,
        );

        $html = Ai::html((string) ($data['html'] ?? ''));

        if ($html === '' || blank($data['title'] ?? null)) {
            throw new RuntimeException(__('qalam-ai-assistant::messages.bad_reply'));
        }

        $group = $post->translation_group ?: (string) Str::ulid();

        if (! $post->translation_group) {
            Post::query()->whereKey($post->id)->update(['translation_group' => $group]);
        }

        $existing = Post::query()->where('translation_group', $group)->where('locale', $locale)->whereKeyNot($post->id)->first();

        if ($existing && $existing->status === Post::DRAFT) {
            $existing->update([
                'title' => Str::limit(trim((string) $data['title']), 250, ''),
                'excerpt' => Str::limit(trim((string) ($data['excerpt'] ?? '')), 300, '') ?: null,
                'content' => self::document($html),
            ]);

            return $existing;
        }

        if ($existing) {
            throw new RuntimeException(__('qalam-ai-assistant::messages.translation_exists'));
        }

        return Post::query()->create([
            'type' => $post->type,
            'locale' => $locale,
            'translation_group' => $group,
            'title' => Str::limit(trim((string) $data['title']), 250, ''),
            'slug' => $post->slug.'-'.$locale,
            'excerpt' => Str::limit(trim((string) ($data['excerpt'] ?? '')), 300, '') ?: null,
            'content' => self::document($html),
            'status' => Post::DRAFT,
            'author_id' => $authorId ?? $post->author_id,
            'featured_media_id' => $post->featured_media_id,
            'parent_id' => $post->parent_id,
        ]);
    }

    public static function altText(Media $media, string $locale): string
    {
        $disk = Storage::disk($media->disk);
        $path = isset($media->variants['large']['path']) && $disk->exists($media->variants['large']['path']) ? $media->variants['large']['path'] : $media->path;

        if (! in_array($media->mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) || ! $disk->exists($path) || $disk->size($path) > 4 * 1024 * 1024) {
            throw new RuntimeException(__('qalam-ai-assistant::messages.unsupported_image'));
        }

        return Str::limit(trim(Ai::ask(
            'Write concise image alt text in '.self::language($locale).' for website accessibility: describe what matters in under 125 characters, no "image of". Output only the alt text.',
            [
                ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $media->mime, 'data' => base64_encode($disk->get($path))]],
                ['type' => 'text', 'text' => 'File name: '.$media->original_name],
            ],
            200,
        ), " \"'\n"), 160, '');
    }

    private static function text(Post $post, int $limit): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $post->content_html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''), 0, $limit);
    }
}
