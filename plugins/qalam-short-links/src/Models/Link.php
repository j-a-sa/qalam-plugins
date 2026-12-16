<?php

namespace QalamShortLinks\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use QalamSeo\Models\Redirect;
use QalamShortLinks\ShortLinks;

class Link extends Model
{
    protected $table = 'qalam_short_links';

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Link $link) {
            $link->code = filled($link->code) ? ShortLinks::cleanCode((string) $link->code) : ShortLinks::newCode();
            $link->target_url = trim((string) $link->target_url);
        });

        static::saved(fn (Link $link) => ShortLinks::sync($link));

        static::deleted(function (Link $link) {
            if ($link->redirect_id) {
                Redirect::query()->find($link->redirect_id)?->delete();
            }
        });
    }

    public function redirect(): BelongsTo
    {
        return $this->belongsTo(Redirect::class);
    }

    public function path(): string
    {
        return ShortLinks::PREFIX.'/'.$this->code;
    }

    public function shortUrl(): string
    {
        return url($this->path());
    }

    public function isLive(): bool
    {
        return $this->is_active && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function clicks(): int
    {
        if ($this->relationLoaded('redirect')) {
            return (int) ($this->redirect?->hits ?? 0);
        }

        return (int) ($this->redirect_id ? Redirect::query()->whereKey($this->redirect_id)->value('hits') : 0);
    }
}
