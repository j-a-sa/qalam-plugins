<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use QalamNewsletter\Tracking;

class AutomationStep extends Model
{
    protected $table = 'qalam_newsletter_automation_steps';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'delay_days' => 'integer', 'delay_hours' => 'integer'];
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class);
    }

    public function delayMinutes(): int
    {
        return max(0, (int) $this->delay_days) * 1440 + max(0, (int) $this->delay_hours) * 60;
    }

    public function delayLabel(): string
    {
        if ($this->delayMinutes() === 0) {
            return __('qalam-newsletter::messages.delay_none');
        }

        return __('qalam-newsletter::messages.delay_after', ['days' => (int) $this->delay_days, 'hours' => (int) $this->delay_hours]);
    }

    /** @return array{opens: int, clicks: int, open_rate: ?float, click_rate: ?float} */
    public function stats(): array
    {
        return Tracking::stats(Tracking::STEP, (int) $this->id, (int) $this->sent_count);
    }
}
