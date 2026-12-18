<?php

namespace QalamComments;

use App\Core\Content\PrivacyPage;
use App\Core\Users\Registration;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use QalamComments\Filament\Resources\Comments\CommentResource;
use QalamComments\Models\Comment;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-comments' => [
                'label' => fn () => __('qalam-comments::messages.privacy_label'),
                'model' => Comment::class,
                'email' => 'email',
                'export' => ['name', 'email', 'body', 'status', 'created_at'],
                'erase' => ['name' => __('qalam-comments::messages.privacy_anonymous'), 'email' => null, 'ip_hash' => null, 'user_agent' => null, 'user_id' => null],
            ],
        ]);

        Hooks::filter('theme.after_content', fn (string $html, array $context = []) => $html.$this->thread($context['post'] ?? null), 50);
        Hooks::action('post.deleted', fn (Post $post) => Comment::query()->where('post_id', $post->id)->delete());
    }

    public function adminResources(): array
    {
        return [CommentResource::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(function () {
            $days = (int) $this->setting('spam_days', 30);

            if ($days > 0) {
                Comment::query()->where('status', Comment::SPAM)->where('created_at', '<', now()->subDays($days))->delete();
            }
        })->daily()->name('qalam-comments:prune');
    }

    public function enabledFor(string $type): bool
    {
        return match ($type) {
            Post::TYPE_POST => (bool) $this->setting('on_posts', true),
            Post::TYPE_PAGE => (bool) $this->setting('on_pages', false),
            default => false,
        };
    }

    public function isOpen(Post|array $post): bool
    {
        $days = (int) $this->setting('close_after_days', 0);
        $published = $post instanceof Post ? $post->published_at : (($post['published_at'] ?? null) ? Carbon::parse($post['published_at']) : null);

        return $days <= 0 || ! $published || $published->copy()->addDays($days)->isFuture();
    }

    public const MAX_DEPTH = 5;

    /** How many levels a thread may nest: 1 means no replies. */
    public function depth(): int
    {
        return min(self::MAX_DEPTH, max(1, (int) $this->setting('thread_depth', 3)));
    }

    /** Top-level comments per page; 0 shows them all. */
    public function perPage(): int
    {
        return min(500, max(0, (int) $this->setting('per_page', 50)));
    }

    public function avatars(): string
    {
        $mode = (string) $this->setting('avatars', 'initials');

        return in_array($mode, ['initials', 'gravatar', 'none'], true) ? $mode : 'initials';
    }

    public function membersOnly(): bool
    {
        return (bool) $this->setting('members_only', false);
    }

    public function thread(mixed $post): string
    {
        if (! is_array($post) || empty($post['id']) || ! $this->enabledFor((string) ($post['type'] ?? ''))) {
            return '';
        }

        $comments = Comment::query()->approved()->where('post_id', $post['id'])->oldest()->oldest('id')->get();
        $children = $comments->groupBy(fn (Comment $c) => (int) $c->parent_id);
        $top = $children->get(0, collect());

        if ($this->setting('order', 'oldest') === 'newest') {
            $top = $top->reverse();
        }

        $perPage = $this->perPage();
        $pages = $perPage > 0 ? max(1, (int) ceil($top->count() / $perPage)) : 1;
        $page = min($pages, max(1, (int) request()->query('cpage', 1)));
        $depth = $this->depth();
        $avatars = $this->avatars();
        $build = function (Comment $comment, int $level) use (&$build, $children, $depth, $avatars): array {
            return $comment->toView($avatars) + [
                'level' => $level,
                'can_reply' => $level < $depth,
                'replies' => $children->get($comment->id, collect())->map(fn (Comment $reply) => $build($reply, $level + 1))->values()->all(),
            ];
        };
        $items = ($perPage > 0 ? $top->forPage($page, $perPage) : $top)->map(fn (Comment $c) => $build($c, 1))->values()->all();
        $user = auth()->user();
        $base = strtok((string) ($post['url'] ?? url()->current()), '#');

        return view('qalam-comments::thread', [
            'post' => $post,
            'items' => $items,
            'count' => $comments->count(),
            'page' => $page,
            'pages' => $pages,
            'pageUrl' => fn (int $n) => $base.($n > 1 ? (str_contains($base, '?') ? '&' : '?').'cpage='.$n : '').'#comments',
            'open' => $this->isOpen($post),
            'action' => url('/qalam-comments/'.$post['id']),
            'token' => \App\Core\Security\AntiBot::token(),
            'requireEmail' => (bool) $this->setting('require_email', true),
            'user' => $user ? ['name' => (string) $user->name] : null,
            'membersOnly' => $this->membersOnly(),
            'loginUrl' => url('/qalam-comments/'.$post['id'].'/sign-in'),
            'signUpUrl' => Registration::enabled() && Registration::defaultRole() !== null ? filament()->getRegistrationUrl() : null,
            'privacyUrl' => PrivacyPage::url(),
            'avatars' => $avatars,
            'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'comments'),
            'dir' => $post['dir'] ?? qalam_dir(),
        ])->render();
    }
}
