<?php

namespace QalamExpenses\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Entry extends Model
{
    public const TYPES = ['expense', 'income', 'transfer'];

    public const REPEATS = ['none', 'monthly', 'quarterly', 'yearly'];

    public const DISK = 'local';

    public const DIRECTORY = 'qalam-expenses';

    public const MAX_KB = 10240;

    public const FILE_TYPES = ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'];

    protected $table = 'qalam_exp_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'next_repeat_on' => 'date',
            'amount' => 'decimal:2',
            'vat' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Entry $entry) {
            $entry->amount = round(abs((float) $entry->amount), 2);
            $entry->vat = min(round(abs((float) $entry->vat), 2), (float) $entry->amount);

            if ($entry->type === 'transfer') {
                $entry->vat = 0;
                $entry->category_id = null;
                $entry->repeat = 'none';
            } else {
                $entry->to_account_id = null;
            }

            if (! in_array($entry->repeat, self::REPEATS, true)) {
                $entry->repeat = 'none';
            }

            if ($entry->repeat === 'none') {
                $entry->next_repeat_on = null;
            } elseif (! $entry->next_repeat_on || $entry->isDirty(['repeat', 'entry_date'])) {
                $entry->next_repeat_on = self::advance($entry->entry_date, $entry->repeat);
            }
        });

        static::updating(function (Entry $entry) {
            if ($entry->isDirty('receipt_path') && $entry->getOriginal('receipt_path')) {
                Storage::disk(self::DISK)->delete((string) $entry->getOriginal('receipt_path'));
            }
        });

        static::deleted(function (Entry $entry) {
            if ($entry->receipt_path) {
                Storage::disk(self::DISK)->delete($entry->receipt_path);
            }
        });
    }

    public static function advance(mixed $date, string $repeat): ?Carbon
    {
        $date = Carbon::parse($date);

        return match ($repeat) {
            'monthly' => $date->copy()->addMonthNoOverflow(),
            'quarterly' => $date->copy()->addMonthsNoOverflow(3),
            'yearly' => $date->copy()->addYearNoOverflow(),
            default => null,
        };
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hasReceipt(): bool
    {
        return $this->receipt_path !== null && $this->receipt_path !== '' && Storage::disk(self::DISK)->exists($this->receipt_path);
    }

    public function net(): float
    {
        return round((float) $this->amount - (float) $this->vat, 2);
    }

    public static function types(): array
    {
        return collect(self::TYPES)->mapWithKeys(fn ($k) => [$k => __('qalam-expenses::messages.type_'.$k)])->all();
    }

    public static function repeats(): array
    {
        return collect(self::REPEATS)->mapWithKeys(fn ($k) => [$k => __('qalam-expenses::messages.repeat_'.$k)])->all();
    }

    public static function typeColor(?string $type): string
    {
        return match ($type) {
            'income' => 'success',
            'transfer' => 'gray',
            default => 'danger',
        };
    }
}
