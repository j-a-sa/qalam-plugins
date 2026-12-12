<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Tag extends Model
{
    protected $table = 'qalam_newsletter_tags';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (Tag $tag) {
            $tag->name = trim((string) $tag->name);
            $slug = self::slugify((string) ($tag->slug ?: $tag->name));
            $base = $slug !== '' ? $slug : 'tag';
            $slug = $base;
            $i = 2;

            while (self::query()->where('slug', $slug)->when($tag->exists, fn ($q) => $q->whereKeyNot($tag->getKey()))->exists()) {
                $slug = $base.'-'.$i++;
            }

            $tag->slug = $slug;
        });
    }

    public function subscribers(): BelongsToMany
    {
        return $this->belongsToMany(Subscriber::class, 'qalam_newsletter_subscriber_tag', 'tag_id', 'subscriber_id')->using(SubscriberTag::class);
    }

    public static function slugify(string $value): string
    {
        return mb_substr(Str::slug($value, '-', null), 0, 70);
    }

    public static function options(): array
    {
        return self::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, int> */
    public static function idsFor(array $values): array
    {
        $values = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $values), fn (string $v) => $v !== ''));

        if ($values === []) {
            return [];
        }

        $slugs = array_map(self::slugify(...), $values);

        return self::query()->whereIn('slug', $slugs)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
