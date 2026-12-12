<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationRun extends Model
{
    public const ACTIVE = 'active';

    public const DONE = 'done';

    public const STOPPED = 'stopped';

    protected $table = 'qalam_newsletter_automation_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_at' => 'datetime', 'last_sent_at' => 'datetime', 'step' => 'integer'];
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class);
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }
}
