<?php

namespace QalamProjects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeEntry extends Model
{
    public const MAX_MINUTES = 1440;

    protected $table = 'qalam_time_entries';

    protected $guarded = ['id'];

    protected $attributes = ['billable' => true, 'minutes' => 0];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'minutes' => 'integer',
            'billable' => 'boolean',
            'started_at' => 'datetime',
            'invoiced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (TimeEntry $entry) {
            $entry->minutes = max(0, min(self::MAX_MINUTES, (int) $entry->minutes));

            if ($entry->task_id && (int) Task::query()->whereKey($entry->task_id)->value('project_id') !== (int) $entry->project_id) {
                $entry->task_id = null;
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNotNull('started_at');
    }

    public function scopeUnbilled(Builder $query): Builder
    {
        return $query->where('billable', true)->whereNull('invoiced_at')->whereNull('started_at')->where('minutes', '>', 0);
    }

    public function isRunning(): bool
    {
        return $this->started_at !== null;
    }

    public function isLocked(): bool
    {
        return $this->invoiced_at !== null;
    }
}
