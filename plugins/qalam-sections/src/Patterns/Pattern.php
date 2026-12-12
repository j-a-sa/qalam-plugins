<?php

namespace QalamSections\Patterns;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;

class Pattern extends Model
{
    protected $table = 'qalam_sections_patterns';

    protected $fillable = ['name', 'content', 'is_template'];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'is_template' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public static function options(): array
    {
        return static::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Saved sections marked as page templates, offered when a new page is created. */
    public static function templateOptions(): array
    {
        return static::query()->where('is_template', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
