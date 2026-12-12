<?php

namespace QalamImport\Models;

use Illuminate\Database\Eloquent\Model;

class MediaTask extends Model
{
    protected $table = 'qalam_import_media';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['featured' => 'boolean'];
    }
}
