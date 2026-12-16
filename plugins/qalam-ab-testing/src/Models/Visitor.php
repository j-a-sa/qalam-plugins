<?php

namespace QalamAbTesting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visitor extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_ab_visitors';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['converted_at' => 'datetime'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(AbTest::class, 'test_id');
    }
}
