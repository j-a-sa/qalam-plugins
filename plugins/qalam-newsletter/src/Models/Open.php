<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Model;

class Open extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_newsletter_opens';

    protected $guarded = ['id'];
}
