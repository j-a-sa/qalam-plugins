<?php

namespace QalamNotify\Models;

use Illuminate\Database\Eloquent\Model;

class Automation extends Model
{
    protected $table = 'qalam_notify_automations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
