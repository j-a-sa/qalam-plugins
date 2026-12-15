<?php

namespace QalamProjects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    public const STATUSES = ['todo', 'doing', 'review', 'done'];

    protected $table = 'qalam_project_tasks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'estimate_hours' => 'decimal:2',
            'done_at' => 'datetime',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Task $task) {
            if (! in_array($task->status, self::STATUSES, true)) {
                $task->status = 'todo';
            }

            if ($task->isDirty('status')) {
                $task->done_at = $task->status === 'done' ? now() : null;
            }
        });

        static::creating(function (Task $task) {
            if (! $task->sort) {
                $task->sort = (int) static::query()->where('project_id', $task->project_id)->max('sort') + 1;
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function isLate(): bool
    {
        return $this->due_on !== null && $this->status !== 'done' && $this->due_on->lt(now()->startOfDay());
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-projects::messages.task_'.$s)])->all();
    }
}
