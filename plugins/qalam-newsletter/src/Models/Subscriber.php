<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use QalamNewsletter\Lifecycle;

class Subscriber extends Model
{
    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const UNSUBSCRIBED = 'unsubscribed';

    protected $table = 'qalam_newsletter_subscribers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'unsubscribed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Subscriber $s) {
            $s->email = mb_strtolower(trim($s->email));
            $s->token ??= Str::random(48);
        });

        static::created(function (Subscriber $s) {
            if ($s->status === self::ACTIVE) {
                Lifecycle::confirmed($s);
            }
        });

        static::updated(function (Subscriber $s) {
            if (! $s->wasChanged('status')) {
                return;
            }

            match ($s->status) {
                self::ACTIVE => Lifecycle::confirmed($s),
                self::UNSUBSCRIBED => Lifecycle::unsubscribed($s),
                default => null,
            };
        });
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'qalam_newsletter_subscriber_tag', 'subscriber_id', 'tag_id')->using(SubscriberTag::class);
    }

    /**
     * Adds existing tags by slug or name; unknown values are ignored. Other plugins call this after
     * saving a subscriber, e.g. $subscriber->tagWith(['webinar']).
     *
     * @return array<int, int> the tag ids that were applied
     */
    public function tagWith(array $tags): array
    {
        $ids = Tag::idsFor($tags);

        if ($ids !== [] && $this->exists) {
            $this->tags()->syncWithoutDetaching($ids);
        }

        return $ids;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE);
    }

    public static function statuses(): array
    {
        return [
            self::ACTIVE => __('qalam-newsletter::messages.status_active'),
            self::PENDING => __('qalam-newsletter::messages.status_pending'),
            self::UNSUBSCRIBED => __('qalam-newsletter::messages.status_unsubscribed'),
        ];
    }

    public function activate(): void
    {
        $this->forceFill(['status' => self::ACTIVE, 'confirmed_at' => $this->confirmed_at ?? now(), 'unsubscribed_at' => null])->save();
    }

    public function unsubscribe(): void
    {
        $this->forceFill(['status' => self::UNSUBSCRIBED, 'unsubscribed_at' => now()])->save();
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    public function unsubscribeUrl(): string
    {
        return url('/qalam-newsletter/unsubscribe/'.$this->token);
    }

    public function confirmUrl(): string
    {
        return url('/qalam-newsletter/confirm/'.$this->token);
    }
}
