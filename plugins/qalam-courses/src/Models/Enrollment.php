<?php

namespace QalamCourses\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use QalamMemberships\Models\Member;

class Enrollment extends Model
{
    protected $table = 'qalam_course_enrollments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['completed' => 'array', 'scores' => 'array', 'completed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(fn (Enrollment $e) => Course::query()->whereKey($e->course_id)->increment('enrollments_count'));
        static::deleted(fn (Enrollment $e) => Course::query()->whereKey($e->course_id)->where('enrollments_count', '>', 0)->decrement('enrollments_count'));
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return list<int> */
    public function done(): array
    {
        return array_values(array_map('intval', (array) $this->completed));
    }

    public function hasDone(Lesson $lesson): bool
    {
        return in_array($lesson->id, $this->done(), true);
    }

    /** Done lessons that still exist, as a share of the course's lessons. */
    public function progress(?array $lessonIds = null): int
    {
        $lessonIds ??= Lesson::query()->where('course_id', $this->course_id)->pluck('id')->all();

        if ($lessonIds === []) {
            return 0;
        }

        return (int) floor(count(array_intersect($this->done(), array_map('intval', $lessonIds))) * 100 / count($lessonIds));
    }

    public static function newCode(): string
    {
        do {
            $code = 'C-'.strtoupper(Str::random(10));
        } while (static::query()->where('certificate_code', $code)->exists());

        return $code;
    }
}
