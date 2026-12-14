<?php

namespace QalamStore\Loyalty;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use QalamMemberships\Models\Member;

class Entry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_store_loyalty_entries';

    protected $guarded = ['id'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
