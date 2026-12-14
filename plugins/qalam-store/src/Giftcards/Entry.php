<?php

namespace QalamStore\Giftcards;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Entry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_store_giftcard_entries';

    protected $guarded = ['id'];

    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }
}
