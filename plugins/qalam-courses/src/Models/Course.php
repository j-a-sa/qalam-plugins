<?php

namespace QalamCourses\Models;

use App\Core\Cache\PageCache;
use App\Core\Arabic\ArabicText;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use QalamMemberships\Access;
use QalamMemberships\Models\Member;

class Course extends Model
{
    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    protected $table = 'qalam_courses';

    protected $guarded = ['id', 'lessons_count', 'enrollments_count'];

    protected function casts(): array
    {
        return ['plan_ids' => 'array', 'certificate' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Course $course) {
            $base = ArabicText::slug((string) ($course->slug ?: $course->title)) ?: 'course';
            $slug = $base;

            for ($i = 2; static::query()->where('slug', $slug)->whereKeyNot($course->id)->exists(); $i++) {
                $slug = $base.'-'.$i;
            }

            $course->slug = $slug;
            $course->level = in_array($course->level, self::LEVELS, true) ? $course->level : null;
            $course->plan_ids = array_values(array_unique(array_filter(array_map('intval', (array) $course->plan_ids)))) ?: null;

            if ($course->image && (str_contains((string) $course->image, '..') || str_contains((string) $course->image, '://'))) {
                $course->image = null;
            }
        });

        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('sort')->orderBy('id');
    }

    /** The course's lessons in order, each already linked back to this course. */
    public function lessonList(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->lessons()->get()->each(fn (Lesson $lesson) => $lesson->setRelation('course', $this));
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function url(?string $locale = null): string
    {
        return Locales::url('/courses/'.$this->slug, $locale);
    }

    public function opensTo(?Member $member): bool
    {
        return Access::allows($member, $this->plan_ids);
    }

    public function enrollmentOf(?Member $member): ?Enrollment
    {
        return $member ? $this->enrollments()->where('member_id', $member->id)->first() : null;
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('uploads')->url((string) $this->image) : null;
    }

    public function descriptionHtml(): string
    {
        return (string) Str::markdown((string) $this->description, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function refreshCount(): void
    {
        $this->forceFill(['lessons_count' => $this->lessons()->count()])->saveQuietly();
    }
}
