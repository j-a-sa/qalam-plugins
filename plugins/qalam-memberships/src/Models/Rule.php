<?php

namespace QalamMemberships\Models;

use App\Core\Cache\PageCache;
use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rule extends Model
{
    protected $table = 'qalam_member_rules';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['plan_ids' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(function () {
            app(PageCache::class)->flush();
            \QalamMemberships\Access::flush();
        });
        static::deleted(function () {
            app(PageCache::class)->flush();
            \QalamMemberships\Access::flush();
        });
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
