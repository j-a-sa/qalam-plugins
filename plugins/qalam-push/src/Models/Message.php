<?php

namespace QalamPush\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    public const STATUSES = ['queued', 'sending', 'sent'];

    protected $table = 'qalam_push_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'sent_count' => 'integer', 'failed_count' => 'integer', 'post_id' => 'integer'];
    }
}
