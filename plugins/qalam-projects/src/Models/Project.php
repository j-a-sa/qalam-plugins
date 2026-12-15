<?php

namespace QalamProjects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use QalamProjects\Projects;

class Project extends Model
{
    public const STATUSES = ['planned', 'active', 'on_hold', 'done', 'cancelled'];

    public const OPEN = ['planned', 'active', 'on_hold'];

    protected $table = 'qalam_projects';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'active', 'billable' => true];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'due_on' => 'date',
            'budget_hours' => 'decimal:2',
            'hourly_rate' => 'decimal:2',
            'billable' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Project $project) {
            $project->code = filled($project->code) ? mb_strtoupper(trim((string) $project->code)) : null;
            $project->client_email = filled($project->client_email) ? mb_strtolower(trim((string) $project->client_email)) : null;
        });
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'qalam_project_members', 'project_id', 'user_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderBy('sort')->orderBy('id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (Projects::canManage($user)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('manager_id', $user->id)
            ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('qalam_project_members')->whereColumn('qalam_project_members.project_id', 'qalam_projects.id')->where('qalam_project_members.user_id', $user->id)));
    }

    public function hasMember(?User $user): bool
    {
        return $user !== null && ((int) $this->manager_id === (int) $user->id || $this->members()->whereKey($user->id)->exists());
    }

    public function minutes(): int
    {
        return (int) $this->entries()->sum('minutes');
    }

    public function rate(): float
    {
        return $this->hourly_rate !== null ? (float) $this->hourly_rate : (float) Projects::setting('hourly_rate', 0);
    }

    public function isLate(): bool
    {
        return $this->due_on !== null && in_array($this->status, self::OPEN, true) && $this->due_on->lt(now()->startOfDay());
    }

    public function clientLabel(): ?string
    {
        return $this->client_name ?: null;
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-projects::messages.status_'.$s)])->all();
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'active' => 'success',
            'planned' => 'info',
            'on_hold' => 'warning',
            default => 'gray',
        };
    }
}
