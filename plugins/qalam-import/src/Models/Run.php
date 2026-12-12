<?php

namespace QalamImport\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Run extends Model
{
    protected $table = 'qalam_import_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['counts' => 'array'];
    }

    public function media(): HasMany
    {
        return $this->hasMany(MediaTask::class, 'run_id');
    }

    public function line(string $text): void
    {
        $this->log = trim(((string) $this->log)."\n".$text);
    }
}
