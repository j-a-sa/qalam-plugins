<?php

namespace QalamJobs\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Job extends Model
{
    public const TYPES = ['full_time', 'part_time', 'contract', 'temporary', 'internship'];

    public const WORKPLACES = ['onsite', 'hybrid', 'remote'];

    /** schema.org employmentType for each type. */
    public const SCHEMA_TYPES = ['full_time' => 'FULL_TIME', 'part_time' => 'PART_TIME', 'contract' => 'CONTRACTOR', 'temporary' => 'TEMPORARY', 'internship' => 'INTERN'];

    protected $table = 'qalam_jobs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['closes_at' => 'datetime', 'is_active' => 'boolean', 'applications_count' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Job $job) {
            $base = ArabicText::slug((string) ($job->slug ?: $job->title)) ?: 'job';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($job->id)->exists()) {
                $slug = $base.'-'.$i++;
            }

            $job->slug = $slug;
            $job->type = in_array($job->type, self::TYPES, true) ? $job->type : 'full_time';
            $job->workplace = in_array($job->workplace, self::WORKPLACES, true) ? $job->workplace : 'onsite';
        });

        static::saved(function (Job $job) {
            if ($job->wasRecentlyCreated || $job->wasChanged(array_diff(array_keys($job->getAttributes()), ['applications_count', 'updated_at']))) {
                app(PageCache::class)->flush();
            }
        });

        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('is_active', true)->where(fn ($q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', now()));
    }

    public function isOpen(): bool
    {
        return $this->is_active && ($this->closes_at === null || $this->closes_at->isFuture());
    }

    public static function departments(): array
    {
        return static::query()->open()->whereNotNull('department')->where('department', '!=', '')->distinct()->orderBy('department')->pluck('department')->all();
    }

    public function url(?string $locale = null): string
    {
        return Locales::url('/jobs/'.rawurlencode($this->slug), $locale);
    }

    public function descriptionHtml(): string
    {
        return (string) Str::markdown((string) $this->description, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function toCard(): array
    {
        return [
            'title' => $this->title,
            'url' => $this->url(),
            'department' => (string) $this->department,
            'location' => (string) $this->location,
            'type' => __('qalam-jobs::messages.type_'.$this->type),
            'workplace' => __('qalam-jobs::messages.workplace_'.$this->workplace),
            'summary' => (string) $this->summary,
            'salary' => (string) $this->salary,
            'closes' => $this->closes_at ? qalam_date($this->closes_at) : null,
        ];
    }

    /** schema.org JobPosting, so the job can appear in Google's job search. */
    public function schema(): array
    {
        $site = (string) app(\App\Core\Settings\Settings::class)->get('general.site_title', config('app.name'));

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $this->title,
            'description' => $this->descriptionHtml() ?: e((string) $this->summary),
            'datePosted' => $this->created_at?->toDateString(),
            'validThrough' => $this->closes_at?->toIso8601String(),
            'employmentType' => self::SCHEMA_TYPES[$this->type] ?? 'OTHER',
            'hiringOrganization' => ['@type' => 'Organization', 'name' => $site, 'sameAs' => url('/')],
            'jobLocation' => $this->workplace !== 'remote' && $this->location ? ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $this->location]] : null,
            'jobLocationType' => $this->workplace === 'remote' ? 'TELECOMMUTE' : null,
            'directApply' => true,
            'url' => $this->url(),
        ], fn ($value) => $value !== null && $value !== '');
    }
}
