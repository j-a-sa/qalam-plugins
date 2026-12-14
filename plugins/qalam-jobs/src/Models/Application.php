<?php

namespace QalamJobs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Application extends Model
{
    public const STATUSES = ['new', 'reviewing', 'interview', 'offer', 'hired', 'rejected'];

    public const DISK = 'local';

    protected $table = 'qalam_job_applications';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::deleted(function (Application $application) {
            if ($application->cv_path) {
                Storage::disk(self::DISK)->delete($application->cv_path);
            }

            Job::query()->whereKey($application->job_id)->where('applications_count', '>', 0)->decrement('applications_count');
        });
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-jobs::messages.status_'.$s)])->all();
    }
}
