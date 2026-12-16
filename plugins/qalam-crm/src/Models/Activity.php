<?php

namespace QalamCrm\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    public const UPDATED_AT = null;

    public const MANUAL = ['note', 'call', 'email', 'meeting'];

    public const KINDS = ['note', 'call', 'email', 'meeting', 'form', 'chat', 'ticket', 'stage', 'task', 'document'];

    protected $table = 'qalam_crm_activities';

    protected $guarded = ['id'];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function manualKinds(): array
    {
        return collect(self::MANUAL)->mapWithKeys(fn ($k) => [$k => __('qalam-crm::messages.kind_'.$k)])->all();
    }
}
