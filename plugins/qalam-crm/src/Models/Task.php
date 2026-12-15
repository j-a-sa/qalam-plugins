<?php

namespace QalamCrm\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $table = 'qalam_crm_tasks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Task $task) {
            if ($task->deal_id && ! $task->contact_id) {
                $task->contact_id = Deal::query()->whereKey($task->deal_id)->value('contact_id');
            }
        });

        static::saved(function (Task $task) {
            if ($task->contact_id && $task->wasChanged('done_at') && $task->done_at) {
                \QalamCrm\Crm::log($task->contact_id, 'task', __('qalam-crm::messages.log_task_done', ['task' => $task->title]), null, $task->deal_id, auth()->id());
            }
        });
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('done_at');
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->whereNull('done_at')->whereNotNull('due_at')->where('due_at', '<', now());
    }

    public function isOverdue(): bool
    {
        return ! $this->done_at && $this->due_at && $this->due_at->isPast();
    }
}
