<?php

namespace QalamExpenses\Models;

use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    public const KINDS = ['bank', 'cash', 'card'];

    protected $table = 'qalam_exp_accounts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function balance(?string $until = null): float
    {
        $sum = fn (string $type, string $column = 'account_id') => (float) Entry::query()->where('type', $type)->where($column, $this->id)
            ->when($until, fn ($q) => $q->whereDate('entry_date', '<=', $until))->sum('amount');

        return round((float) $this->opening_balance + $sum('income') - $sum('expense') - $sum('transfer') + $sum('transfer', 'to_account_id'), 2);
    }

    public static function kinds(): array
    {
        return collect(self::KINDS)->mapWithKeys(fn ($k) => [$k => __('qalam-expenses::messages.account_'.$k)])->all();
    }

    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
