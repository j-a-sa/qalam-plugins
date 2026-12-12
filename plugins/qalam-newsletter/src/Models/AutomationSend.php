<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationSend extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_newsletter_automation_sends';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ok' => 'boolean'];
    }
}
