<?php

namespace QalamComments\Models;

use App\Core\Cache\PageCache;
use App\Models\Post;
use App\Themes\ViewData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comment extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const SPAM = 'spam';

    protected $table = 'qalam_comments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_staff' => 'boolean', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Comment $comment) {
            if ($comment->status === self::APPROVED && ! $comment->approved_at) {
                $comment->approved_at = now();
            }
        });

        static::saved(function (Comment $comment) {
            if ($comment->status === self::APPROVED || $comment->getOriginal('status') === self::APPROVED || $comment->wasChanged('status')) {
                $comment->forgetCachedPage();
            }
        });

        static::deleted(fn (Comment $comment) => $comment->forgetCachedPage());
    }

    /** Comments only show under their own post, so only that page is dropped from the page cache. */
    public function forgetCachedPage(): void
    {
        $cache = app(PageCache::class);
        $post = $this->post;

        if (! $post) {
            $cache->flush();

            return;
        }

        $url = parse_url(ViewData::postUrl($post));
        $cache->forget(($url['path'] ?? '/').(isset($url['query']) ? '?'.$url['query'] : ''));
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::APPROVED);
    }

    public static function statuses(): array
    {
        return [
            self::PENDING => __('qalam-comments::messages.status_pending'),
            self::APPROVED => __('qalam-comments::messages.status_approved'),
            self::SPAM => __('qalam-comments::messages.status_spam'),
        ];
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];

        return mb_strtoupper(mb_substr($parts[0], 0, 1).(isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
    }

    public function hue(): int
    {
        return hexdec(substr(md5(mb_strtolower((string) ($this->email ?: $this->name))), 0, 4)) % 360;
    }

    /** A Gravatar address for the commenter's email, used only when the site owner chose Gravatar avatars. */
    public function gravatar(): ?string
    {
        $email = mb_strtolower(trim((string) $this->email));

        return $email === '' ? null : 'https://www.gravatar.com/avatar/'.hash('sha256', $email).'?s=96&d=identicon&r=g';
    }

    public function toView(string $avatars = 'initials'): array
    {
        return [
            'id' => $this->id,
            'avatar' => $avatars === 'gravatar' ? $this->gravatar() : null,
            'name' => $this->name,
            'initials' => $this->initials(),
            'hue' => $this->hue(),
            'staff' => $this->is_staff,
            'body' => nl2br(e($this->body), false),
            'date' => $this->created_at?->toIso8601String(),
            'human' => $this->created_at ? qalam_date($this->created_at->toIso8601String()) : '',
        ];
    }
}
