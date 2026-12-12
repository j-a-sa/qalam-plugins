<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_newsletter_deliveries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ok' => 'boolean'];
    }
}
