<?php

namespace QalamKnowledgeBase\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Feedback extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_kb_feedback';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['helpful' => 'boolean'];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
