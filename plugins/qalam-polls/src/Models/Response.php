<?php

namespace QalamPolls\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Response extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_poll_responses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'score' => 'integer'];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }
}
