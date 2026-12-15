<?php

namespace QalamExpenses\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'qalam_exp_categories';

    protected $guarded = ['id'];

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public static function options(string $kind): array
    {
        return static::query()->where('kind', $kind)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function keyed(string $key, string $kind = 'expense'): self
    {
        return static::query()->firstOrCreate(['key' => $key], ['name' => __('qalam-expenses::messages.category_'.$key), 'kind' => $kind]);
    }
}
