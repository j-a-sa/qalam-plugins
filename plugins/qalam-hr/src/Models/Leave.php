<?php

namespace QalamHr\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use QalamHr\Hr;

class Leave extends Model
{
    public const TYPES = ['annual', 'sick', 'unpaid', 'other'];

    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $table = 'qalam_hr_leaves';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'days' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Leave $leave) {
            if ($leave->starts_on && $leave->ends_on && $leave->ends_on->lt($leave->starts_on)) {
                [$leave->starts_on, $leave->ends_on] = [$leave->ends_on, $leave->starts_on];
            }

            if ($leave->starts_on && $leave->ends_on) {
                $leave->days = Hr::workingDays($leave->starts_on, $leave->ends_on);
            }
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public static function types(): array
    {
        return collect(self::TYPES)->mapWithKeys(fn ($s) => [$s => __('qalam-hr::messages.leave_'.$s)])->all();
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-hr::messages.leave_status_'.$s)])->all();
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'approved' => 'success',
            'rejected' => 'danger',
            default => 'warning',
        };
    }
}
