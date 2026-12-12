<?php

namespace QalamMemberships;

use App\Models\Post;
use Illuminate\Support\Facades\Auth;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Rule;
use Throwable;

final class Access
{
    public static function member(): ?Member
    {
        try {
            $member = Auth::guard('member')->user();
        } catch (Throwable) {
            return null;
        }

        if (! $member instanceof Member || $member->status === 'suspended') {
            // A suspended member's session counts as signed out everywhere on the site.
            return null;
        }

        // A session belongs to the password it was opened with: after a password change or reset,
        // other browsers still signed in with the old password are signed out.
        try {
            $session = request()->hasSession() ? request()->session() : null;
        } catch (Throwable) {
            $session = null;
        }

        if ($session) {
            $stored = $session->get(self::SESSION_KEY);

            if ($stored === null) {
                $session->put(self::SESSION_KEY, self::fingerprint($member));
            } elseif (! hash_equals((string) $stored, self::fingerprint($member))) {
                Auth::guard('member')->logout();
                $session->forget(self::SESSION_KEY);

                return null;
            }
        }

        return $member;
    }

    public const SESSION_KEY = 'qalam_member_pw';

    /** Ties a session to the member's current password hash (not reversible, changes with the password). */
    public static function fingerprint(Member $member): string
    {
        return hash_hmac('sha256', (string) $member->getAuthPassword(), (string) config('app.key'));
    }

    /** Called after login, join and the member's own password change, for the session in use. */
    public static function bindSession(Member $member): void
    {
        if (request()->hasSession()) {
            request()->session()->put(self::SESSION_KEY, self::fingerprint($member));
        }
    }

    /**
     * All rules are read once per request (sites have few), so a listing of many posts does not run a
     * query per post. A post without its own rule uses the rule of a translation of it.
     */
    public static function rule(int $postId): ?Rule
    {
        $attributes = request()->attributes;
        $all = $attributes->get('qalam.member_rules');

        if (! is_array($all)) {
            $all = ['post' => [], 'group' => [], 'groups' => []];

            foreach (Rule::query()->with('post:id,translation_group')->orderBy('id')->get() as $rule) {
                $all['post'][(int) $rule->post_id] ??= $rule;

                if ($group = $rule->post?->translation_group) {
                    $all['group'][(string) $group] ??= $rule;
                }
            }

            $attributes->set('qalam.member_rules', $all);
        }

        if (isset($all['post'][$postId])) {
            return $all['post'][$postId];
        }

        if ($all['group'] === []) {
            return null;
        }

        if (! array_key_exists($postId, $all['groups'])) {
            $all['groups'][$postId] = (string) Post::query()->whereKey($postId)->value('translation_group');
            $attributes->set('qalam.member_rules', $all);
        }

        return $all['group'][$all['groups'][$postId]] ?? null;
    }

    public static function flush(): void
    {
        request()->attributes->remove('qalam.member_rules');
    }

    public static function allows(?Member $member, ?array $planIds): bool
    {
        if (! $member || ! $member->isActive()) {
            return false;
        }

        $planIds = array_values(array_filter(array_map('intval', (array) $planIds)));

        return $planIds === [] || in_array((int) $member->plan_id, $planIds, true);
    }

    public static function gate(string $html, mixed $post): string
    {
        // This filter is an access check: if it cannot decide (database or view error), it must
        // hide the post instead of letting the core fall back to the full, ungated content.
        // Catching here also keeps the plugin from being switched off by safe mode, which would
        // leave every members-only post public.
        try {
            $member = self::member();

            if ($member) {
                request()->attributes->set('qalam.no_cache', true);
            }

            if ($post instanceof Post && ($rule = self::rule($post->id)) && ! self::allows($member, $rule->plan_ids)) {
                $html = self::teaser($html, $member, $rule->plan_ids);
            }

            return self::sections($html, $member);
        } catch (Throwable $e) {
            report($e);
            request()->attributes->set('qalam.no_cache', true);

            return self::unavailable();
        }
    }

    /** Shown instead of the post when the members-only check itself fails. */
    public static function unavailable(): string
    {
        try {
            $text = (string) __('qalam-memberships::messages.content_unavailable');
        } catch (Throwable) {
            $text = 'This content is temporarily unavailable. Please try again shortly.';
        }

        return '<p class="qalam-members-unavailable">'.e($text).'</p>';
    }

    /** Posts (and their translations) the current visitor may not read in full. */
    public static function hiddenPostIds(): array
    {
        $member = self::member();
        $ids = [];

        foreach (Rule::query()->get(['post_id', 'plan_ids']) as $rule) {
            if (! self::allows($member, $rule->plan_ids)) {
                $ids[] = (int) $rule->post_id;
            }
        }

        if ($ids === []) {
            return [];
        }

        $groups = Post::query()->whereIn('id', $ids)->whereNotNull('translation_group')->pluck('translation_group');

        if ($groups->isNotEmpty()) {
            $ids = [...$ids, ...Post::query()->whereIn('translation_group', $groups)->pluck('id')->map(fn ($id) => (int) $id)->all()];
        }

        return array_values(array_unique($ids));
    }

    /** Search filter: never match members-only posts the visitor can't read (their hidden text is indexed). */
    public static function withoutHiddenPosts(mixed $query): mixed
    {
        if (! $query instanceof \Illuminate\Database\Eloquent\Builder) {
            return $query;
        }

        try {
            $hidden = self::hiddenPostIds();
        } catch (Throwable $e) {
            report($e);

            return $query->whereRaw('1 = 0');
        }

        return $hidden === [] ? $query : $query->whereNotIn('id', $hidden);
    }

    /** Automatic summaries of a members-only post are no longer than its teaser. */
    public static function summary(string $text, mixed $post): string
    {
        try {
            if (! $post instanceof Post || ! ($rule = self::rule($post->id)) || self::allows(self::member(), $rule->plan_ids)) {
                return $text;
            }

            $words = max(0, (int) Plugin::config('teaser_words', 60));

            return $words === 0 ? '' : \Illuminate\Support\Str::words($text, $words);
        } catch (Throwable $e) {
            report($e);

            return '';
        }
    }

    public static function teaser(string $html, ?Member $member, ?array $planIds): string
    {
        $words = max(0, (int) Plugin::config('teaser_words', 60));
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>'], ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $parts = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $preview = implode(' ', array_slice($parts, 0, $words)).(count($parts) > $words ? '…' : '');

        return ($preview !== '' ? '<p>'.e($preview).'</p>' : '').self::cta($member, $planIds);
    }

    public static function cta(?Member $member, ?array $planIds): string
    {
        return view('qalam-memberships::locked', [
            'member' => $member,
            'plans' => array_values(array_filter(array_map('intval', (array) $planIds))),
            'login' => Plugin::url('/login?return='.rawurlencode(request()->getRequestUri())),
            'join' => Plugin::url('/join'),
            'account' => Plugin::url('/account'),
        ])->render();
    }

    public static function sections(string $html, ?Member $member): string
    {
        if (! str_contains($html, 'data-qalam-members')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-members="([^"]+)"[^>]*></div>~', function (array $m) use ($member) {
            try {
                $data = json_decode(decrypt(html_entity_decode($m[1], ENT_QUOTES)), true, 8, JSON_THROW_ON_ERROR);
            } catch (Throwable $e) {
                report($e);

                return '';
            }

            if (! self::allows($member, (array) ($data['plans'] ?? []))) {
                return self::cta($member, (array) ($data['plans'] ?? []));
            }

            return '<div class="qalam-members-section">'.nl2br(e((string) ($data['text'] ?? '')), false).'</div>';
        }, $html);
    }
}
