<?php

namespace QalamAbTesting\Models;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use QalamAbTesting\Ab;
use Throwable;

class AbTest extends Model
{
    public const STATUSES = ['draft', 'running', 'stopped'];

    public const GOALS = ['page', 'form', 'order'];

    protected $table = 'qalam_ab_tests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['split' => 'integer', 'started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (AbTest $test) {
            $test->page_path = Ab::path((string) $test->page_path);
            $test->variant_path = Ab::path((string) $test->variant_path);
            $test->goal_path = $test->goal_type === 'page' && filled($test->goal_path) ? Ab::path((string) $test->goal_path) : null;
            $test->split = max(5, min(95, (int) ($test->split ?: 50)));
        });

        static::saved(fn () => self::flush());
        static::deleted(fn () => self::flush());
    }

    public static function flush(): void
    {
        try {
            app(PageCache::class)->flush();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function visitors(): HasMany
    {
        return $this->hasMany(Visitor::class, 'test_id');
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-ab-testing::messages.status_'.$s)])->all();
    }

    public static function goals(): array
    {
        return collect(self::GOALS)->mapWithKeys(fn ($g) => [$g => __('qalam-ab-testing::messages.goal_'.$g)])->all();
    }
}
