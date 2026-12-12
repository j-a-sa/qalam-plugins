<?php

namespace QalamPopups\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_popup_leads';

    protected $guarded = ['id'];

    public function popup(): BelongsTo
    {
        return $this->belongsTo(Popup::class);
    }
}
