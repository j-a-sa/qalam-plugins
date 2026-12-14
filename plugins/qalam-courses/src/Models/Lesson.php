<?php

namespace QalamCourses\Models;

use App\Core\Cache\PageCache;
use App\Core\Arabic\ArabicText;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Lesson extends Model
{
    protected $table = 'qalam_course_lessons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_preview' => 'boolean', 'quiz' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (Lesson $lesson) {
            $base = ArabicText::slug((string) ($lesson->slug ?: $lesson->title)) ?: 'lesson';
            $slug = $base;

            for ($i = 2; static::query()->where('course_id', $lesson->course_id)->where('slug', $slug)->whereKeyNot($lesson->id)->exists(); $i++) {
                $slug = $base.'-'.$i;
            }

            $lesson->slug = $slug;
            $lesson->quiz = self::cleanQuiz((array) $lesson->quiz) ?: null;
            $lesson->pass_mark = max(0, min(100, (int) ($lesson->pass_mark ?? 70)));

            if ($lesson->video_url && ! str_starts_with((string) $lesson->video_url, 'https://')) {
                $lesson->video_url = null;
            }
        });

        static::saved(function (Lesson $lesson) {
            Course::query()->find($lesson->course_id)?->refreshCount();
            app(PageCache::class)->flush();
        });

        static::deleted(function (Lesson $lesson) {
            Course::query()->find($lesson->course_id)?->refreshCount();
            app(PageCache::class)->flush();
        });
    }

    /** Keeps questions with text and at least two options, one of them marked right. */
    public static function cleanQuiz(array $quiz): array
    {
        $clean = [];

        foreach ($quiz as $question) {
            $text = trim((string) ($question['question'] ?? ''));
            $options = [];

            foreach ((array) ($question['options'] ?? []) as $option) {
                $label = trim((string) ($option['text'] ?? ''));

                if ($label !== '') {
                    $options[] = ['text' => mb_substr($label, 0, 300), 'correct' => (bool) ($option['correct'] ?? false)];
                }
            }

            if ($text !== '' && count($options) >= 2 && collect($options)->contains('correct', true)) {
                $clean[] = ['question' => mb_substr($text, 0, 500), 'options' => $options];
            }
        }

        return $clean;
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function url(?string $locale = null): string
    {
        return Locales::url('/courses/'.$this->course->slug.'/'.$this->slug, $locale);
    }

    public function bodyHtml(): string
    {
        return (string) Str::markdown((string) $this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function hasQuiz(): bool
    {
        return is_array($this->quiz) && $this->quiz !== [];
    }

    /** Percentage of right answers; $answers maps question index to the chosen option index. */
    public function mark(array $answers): int
    {
        $quiz = (array) $this->quiz;

        if ($quiz === []) {
            return 100;
        }

        $right = 0;

        foreach ($quiz as $i => $question) {
            $choice = $answers[$i] ?? null;

            if (is_numeric($choice) && ($question['options'][(int) $choice]['correct'] ?? false) === true) {
                $right++;
            }
        }

        return (int) round($right * 100 / count($quiz));
    }

    /** A privacy-friendly player address for YouTube and Vimeo links, or null for other links. */
    public function embedUrl(): ?string
    {
        $url = (string) $this->video_url;

        if (preg_match('#^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1].'?rel=0';
        }

        if (preg_match('#^https://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})(?:/([0-9a-f]{6,20}))?#', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1].(isset($m[2]) && $m[2] !== '' ? '?h='.$m[2] : '');
        }

        return null;
    }
}
