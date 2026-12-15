<?php

namespace QalamHr\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    public const STATUSES = ['onboarding', 'active', 'on_leave', 'left'];

    public const CONTRACTS = ['full_time', 'part_time', 'contract', 'intern'];

    protected $table = 'qalam_hr_employees';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'hired_on' => 'date',
            'left_on' => 'date',
            'salary' => 'decimal:2',
            'annual_leave' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Employee $employee) {
            if (blank($employee->number)) {
                $employee->number = self::nextNumber();
            }
        });

        static::saving(function (Employee $employee) {
            if ($employee->status === 'left' && ! $employee->left_on) {
                $employee->left_on = now()->toDateString();
            }

            if ($employee->manager_id && (int) $employee->manager_id === (int) $employee->id) {
                $employee->manager_id = null;
            }
        });

        static::deleting(function (Employee $employee) {
            $employee->documents()->get()->each->delete();
        });
    }

    public static function nextNumber(): string
    {
        $last = (int) static::query()->where('number', 'like', 'EMP-%')->get(['number'])
            ->map(fn (Employee $e) => (int) substr((string) $e->number, 4))->max();

        return 'EMP-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(Leave::class)->orderByDesc('starts_on');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderBy('expires_on');
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('status', '!=', 'left');
    }

    public function yearsOfService(): float
    {
        return $this->hired_on ? round($this->hired_on->floatDiffInYears(now()), 1) : 0.0;
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-hr::messages.status_'.$s)])->all();
    }

    public static function contracts(): array
    {
        return collect(self::CONTRACTS)->mapWithKeys(fn ($s) => [$s => __('qalam-hr::messages.contract_'.$s)])->all();
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'active' => 'success',
            'onboarding' => 'info',
            'on_leave' => 'warning',
            default => 'gray',
        };
    }
}
