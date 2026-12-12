<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Model;

class Click extends Model
{
    protected $table = 'qalam_newsletter_clicks';

    protected $guarded = ['id'];
}
