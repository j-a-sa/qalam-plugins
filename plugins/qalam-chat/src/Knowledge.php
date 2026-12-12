<?php

namespace QalamChat;

use App\Core\Arabic\ArabicText;
use App\Models\Post;
use App\Plugins\PluginManager;
use App\Themes\ViewData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Knowledge
{
    private const STOP = ['ما', 'ماذا', 'كيف', 'هل', 'متى', 'اين', 'لماذا', 'من', 'في', 'على', 'الى', 'عن', 'هو', 'هي', 'لديكم', 'عندكم', 'the', 'and', 'what', 'how', 'is', 'are', 'do', 'you', 'can', 'for', 'with', 'your'];

    public static function terms(string $question): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', ArabicText::normalize(mb_strtolower($question)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_map(fn ($w) => preg_replace('/^(وال|بال|كال|فال|لل|ال)(?=\p{L}{3,})/u', '', $w) ?? $w, $words);

        $stop = array_map(fn ($w) => ArabicText::normalize($w), self::STOP);

        return array_slice(array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, $stop, true)))), 0, 8);
    }

    public static function faq(string $question, string $locale, int $limit = 3): array
    {
        if (! app(PluginManager::class)->isActive('qalam-sections') || ! Schema::hasTable('qalam_faq_items')) {
            return [];
        }

        $terms = self::terms($question);

        if ($terms === []) {
            return [];
        }

        $rows = \Illuminate\Support\Facades\DB::table('qalam_faq_items')->where('is_active', true)->where('locale', $locale)->get(['question', 'answer']);

        return $rows->map(function ($row) use ($terms) {
            $hay = ArabicText::normalize(mb_strtolower($row->question.' '.strip_tags((string) $row->answer)));
            $q = ArabicText::normalize(mb_strtolower($row->question));
            $score = 0;

            foreach ($terms as $term) {
                $score += (str_contains($q, $term) ? 3 : 0) + (str_contains($hay, $term) ? 1 : 0);
            }

            return ['question' => $row->question, 'answer' => trim(strip_tags((string) $row->answer)), 'score' => $score];
        })->filter(fn ($r) => $r['score'] >= max(2, (int) ceil(count($terms) * 1.2)))->sortByDesc('score')->take($limit)->values()->all();
    }

    /**
     * Leaves out posts that qalam-memberships restricts to members: a rule on the post itself
     * or on any translation of it (the same lookup as QalamMemberships\Access::rule()). The
     * visitor asking the chat is anonymous, so gated text must never reach the AI context.
     */
    public static function withoutMembersOnly(Builder $query): Builder
    {
        if (! app(PluginManager::class)->isActive('qalam-memberships') || ! Schema::hasTable('qalam_member_rules')) {
            return $query;
        }

        $ruled = DB::table('qalam_member_rules')->select('post_id');

        return $query->whereNotIn('id', $ruled)->where(function ($q) use ($ruled) {
            $q->whereNull('translation_group')->orWhereNotIn('translation_group', Post::query()->whereIn('id', $ruled)->whereNotNull('translation_group')->select('translation_group'));
        });
    }

    public static function posts(string $question, string $locale, int $limit = 4): array
    {
        $terms = self::terms($question);

        if ($terms === []) {
            return [];
        }

        $query = Post::query()->published()->where('noindex', false)->where('locale', $locale)
            ->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $q->orWhere('search_text', 'like', '%'.addcslashes($term, '%_\\').'%');
                }
            });

        $candidates = self::withoutMembersOnly($query)
            ->latest('published_at')->limit(40)->get(['id', 'type', 'slug', 'title', 'excerpt', 'content_html', 'search_text', 'locale']);

        return $candidates->map(function (Post $post) use ($terms) {
            $title = ArabicText::normalize(mb_strtolower($post->title));
            $score = 0;

            foreach ($terms as $term) {
                $score += (str_contains($title, $term) ? 3 : 0) + min(3, substr_count((string) $post->search_text, $term));
            }

            return ['post' => $post, 'score' => $score];
        })->sortByDesc('score')->take($limit)->map(fn ($r) => [
            'title' => $r['post']->title,
            'url' => ViewData::postUrl($r['post']),
            'text' => mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $r['post']->content_html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''), 0, 1500),
            'score' => $r['score'],
        ])->values()->all();
    }
}
