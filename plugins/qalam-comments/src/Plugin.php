<?php

namespace QalamComments;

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

    public function thread(mixed $post): string
    {
        if (! is_array($post) || empty($post['id']) || ! $this->enabledFor((string) ($post['type'] ?? ''))) {
            return '';
        }

        $comments = Comment::query()->approved()->where('post_id', $post['id'])->oldest()->get();
        $top = $comments->whereNull('parent_id');
        $children = $comments->whereNotNull('parent_id')->groupBy('parent_id');
        $items = $top->map(fn (Comment $c) => $c->toView() + [
            'replies' => ($children[$c->id] ?? collect())->map(fn (Comment $r) => $r->toView())->values()->all(),
        ])->values()->all();

        return view('qalam-comments::thread', [
            'post' => $post,
            'items' => $items,
            'count' => $comments->count(),
            'open' => $this->isOpen($post),
            'action' => url('/qalam-comments/'.$post['id']),
            'token' => \App\Core\Security\AntiBot::token(),
            'requireEmail' => (bool) $this->setting('require_email', true),
            'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'comments'),
            'dir' => $post['dir'] ?? qalam_dir(),
        ])->render();
    }
}
