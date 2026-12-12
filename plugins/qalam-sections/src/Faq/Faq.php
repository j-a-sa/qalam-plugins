<?php

namespace QalamSections\Faq;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    protected $table = 'qalam_faq_items';

    protected $fillable = ['group', 'locale', 'question', 'answer', 'sort', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Faq $faq) {
            $faq->group = ArabicText::slug((string) $faq->group) ?: 'general';
        });
        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public static function groups(): array
    {
        return static::query()->distinct()->orderBy('group')->pluck('group', 'group')->all();
    }
}
