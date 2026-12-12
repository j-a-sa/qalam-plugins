<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Model;

class SyncJob extends Model
{
    protected $table = 'qalam_newsletter_sync_jobs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'available_at' => 'datetime', 'failed_at' => 'datetime'];
    }
}
