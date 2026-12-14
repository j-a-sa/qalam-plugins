<?php

namespace QalamCourses\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use QalamCourses\Models\Course;
use QalamCourses\Models\Enrollment;
use QalamCourses\Models\Lesson;
use QalamCourses\Plugin;
use QalamMemberships\Access;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Plan;
use QalamMemberships\Plugin as Members;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CourseController
{
    public function index(): Response
    {
        $locale = FrontendController::bootLocale();
        $title = (string) Plugin::get()?->setting('title_'.$locale) ?: __('qalam-courses::messages.page_title');
        $courses = Course::query()->visible()->orderBy('sort')->orderByDesc('id')->get()->map(fn (Course $c) => [
            'title' => $c->title, 'summary' => (string) $c->summary, 'url' => $c->url(), 'image' => $c->imageUrl(),
            'level' => $c->level ? __('qalam-courses::messages.level_'.$c->level) : null, 'lessons' => (int) $c->lessons_count,
        ])->all();

        return $this->render($title, view('qalam-courses::list', ['title' => $title, 'courses' => $courses, 'intro' => (string) Plugin::get()?->setting('intro_'.$locale)])->render(), [
            'title' => $title, 'canonical' => Locales::url('/courses', $locale),
        ]);
    }

    public function show(Request $request, string $course): Response
    {
        $locale = FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $record = $this->course($course);
        $member = Access::member();
        $enrollment = $record->enrollmentOf($member);
        $lessons = $record->lessonList();
        $allowed = $record->opensTo($member);

        $html = view('qalam-courses::course', [
            'course' => $record,
            'lessons' => $this->outline($record, $lessons, $enrollment),
            'enrollment' => $enrollment,
            'progress' => $enrollment?->progress($lessons->pluck('id')->all()) ?? 0,
            'member' => $member,
            'allowed' => $allowed,
            'plans' => $allowed || ! $record->plan_ids ? [] : Plan::query()->whereIn('id', $record->plan_ids)->orderBy('sort')->pluck('name')->all(),
            'login' => Members::url('/login').'?return='.rawurlencode('/'.ltrim($request->path(), '/')),
            'join' => Members::url('/join'),
            'account' => Members::url('/account'),
            'enroll' => route('qalam-courses.enroll', $record->id),
            'next' => $enrollment ? $this->nextLesson($lessons, $enrollment) : null,
            'notice' => match (true) {
                $request->query('locked') === '1' => __('qalam-courses::messages.locked'),
                $request->query('order') === '1' => __('qalam-courses::messages.in_order'),
                $request->query('plan') === '1' => __('qalam-courses::messages.need_plan'),
                default => null,
            },
            'certificate' => $enrollment?->certificate_code ? $this->certificateUrl($enrollment->certificate_code) : null,
            'schema' => json_encode(array_filter([
                '@context' => 'https://schema.org', '@type' => 'Course', 'name' => $record->title,
                'description' => (string) ($record->summary ?: str($record->description)->limit(300)), 'url' => $record->url(),
                'provider' => ['@type' => 'Organization', 'name' => self::siteName(), 'sameAs' => url('/')],
            ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
        ])->render();

        return $this->render($record->title, $html, ['title' => $record->title, 'description' => $record->summary, 'canonical' => $record->url($locale), 'image' => $record->imageUrl()]);
    }

    public function lesson(Request $request, string $course, string $lesson): Response
    {
        FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $record = $this->course($course);
        $lessons = $record->lessonList();
        $current = $lessons->firstWhere('slug', $lesson);
        abort_unless($current instanceof Lesson, 404);
        $member = Access::member();
        $enrollment = $record->enrollmentOf($member);
        $enrolled = $enrollment && $record->opensTo($member);

        if (! $current->is_preview && ! $enrolled) {
            return redirect()->to($record->url().'?locked=1');
        }

        if ($enrolled && ! $this->reachable($lessons, $current, $enrollment)) {
            return redirect()->to($record->url().'?order=1');
        }

        $index = $lessons->search(fn (Lesson $l) => $l->id === $current->id);
        $html = view('qalam-courses::lesson', [
            'course' => $record,
            'lesson' => $current,
            'lessons' => $this->outline($record, $lessons, $enrollment),
            'enrollment' => $enrolled ? $enrollment : null,
            'done' => $enrolled && $enrollment->hasDone($current),
            'progress' => $enrolled ? $enrollment->progress($lessons->pluck('id')->all()) : 0,
            'previous' => $index > 0 ? $lessons[$index - 1]->url() : null,
            'following' => $index < $lessons->count() - 1 ? $lessons[$index + 1] : null,
            'complete' => route('qalam-courses.complete', $current->id),
            'score' => is_numeric($request->query('score')) ? (int) $request->query('score') : null,
            'finished' => $request->query('finished') === '1',
            'certificate' => $enrolled && $enrollment->certificate_code ? $this->certificateUrl($enrollment->certificate_code) : null,
        ])->render();

        $response = $this->render($current->title.' · '.$record->title, $html, ['title' => $current->title.' · '.$record->title, 'noindex' => ! $current->is_preview]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function enroll(Request $request, int $course): RedirectResponse
    {
        FrontendController::bootLocale();
        $record = Course::query()->visible()->findOrFail($course);
        $member = Access::member();

        if (! $member) {
            return redirect()->to(Members::url('/login').'?return='.rawurlencode(parse_url($record->url(), PHP_URL_PATH) ?: '/'));
        }

        if (! $record->opensTo($member)) {
            return redirect()->to($record->url().'?plan=1');
        }

        $enrollment = Enrollment::query()->firstOrCreate(['course_id' => $record->id, 'member_id' => $member->id], ['completed' => []]);

        if ($enrollment->wasRecentlyCreated) {
            Hooks::doAction('qalam-courses.enrolled', $enrollment);
        }

        $lessons = $record->lessonList();
        $next = $this->nextLesson($lessons, $enrollment);

        return redirect()->to($next ? $next->url() : $record->url());
    }

    public function complete(Request $request, int $lesson): RedirectResponse
    {
        FrontendController::bootLocale();
        $current = Lesson::query()->with('course')->findOrFail($lesson);
        $record = $current->course;
        abort_unless($record && $record->is_active, 404);
        $member = Access::member();
        $enrollment = $record->enrollmentOf($member);

        if (! $member || ! $enrollment || ! $record->opensTo($member)) {
            return redirect()->to($record->url().'?locked=1');
        }

        $lessons = $record->lessonList();

        if (! $this->reachable($lessons, $current, $enrollment)) {
            return redirect()->to($record->url().'?order=1');
        }

        if ($current->hasQuiz()) {
            $answers = $request->input('answers', []);
            $score = $current->mark(is_array($answers) ? $answers : []);
            $scores = (array) $enrollment->scores;
            $scores[$current->id] = max($score, (int) ($scores[$current->id] ?? 0));
            $enrollment->forceFill(['scores' => $scores])->save();

            if ($score < $current->pass_mark) {
                return redirect()->to($current->url().'?score='.$score.'#quiz');
            }
        }

        $finished = DB::transaction(function () use ($enrollment, $current, $lessons, $record) {
            $fresh = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $done = array_values(array_unique([...$fresh->done(), $current->id]));
            $fresh->completed = $done;
            $all = $lessons->pluck('id')->map(fn ($id) => (int) $id)->all();
            $justFinished = $fresh->completed_at === null && array_diff($all, $done) === [];

            if ($justFinished) {
                $fresh->completed_at = now();
                $fresh->certificate_code = $record->certificate ? Enrollment::newCode() : null;
            }

            $fresh->save();

            return $justFinished ? $fresh : null;
        });

        if ($finished) {
            $this->congratulate($finished, $record);
            Hooks::doAction('qalam-courses.completed', $finished);

            return redirect()->to($current->url().'?finished=1#done');
        }

        $next = $this->nextLesson($lessons, $enrollment->fresh());

        return redirect()->to($next ? $next->url() : $record->url());
    }

    public function certificate(string $code): Response
    {
        $locale = FrontendController::bootLocale();
        $enrollment = Enrollment::query()->with(['course', 'member'])->where('certificate_code', $code)->whereNotNull('completed_at')->first();
        abort_unless($enrollment && $enrollment->course && $enrollment->member, 404);
        $signature = (string) Plugin::get()?->setting('signature') ?: self::siteName();

        $response = $this->render(__('qalam-courses::messages.certificate'), view('qalam-courses::certificate', [
            'name' => $enrollment->member->name,
            'course' => $enrollment->course->title,
            'date' => qalam_date($enrollment->completed_at),
            'code' => $enrollment->certificate_code,
            'signature' => $signature,
            'url' => $this->certificateUrl($enrollment->certificate_code, $locale),
        ])->render(), ['title' => __('qalam-courses::messages.certificate').' · '.$enrollment->course->title, 'noindex' => true]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    private function course(string $slug): Course
    {
        $course = Course::query()->visible()->where('slug', $slug)->first();
        abort_unless($course instanceof Course, 404);

        return $course;
    }

    /** @return list<array{title: string, url: string, minutes: ?int, preview: bool, done: bool, quiz: bool, id: int}> */
    private function outline(Course $course, Collection $lessons, ?Enrollment $enrollment): array
    {
        return $lessons->map(fn (Lesson $l) => [
            'id' => $l->id, 'title' => $l->title, 'url' => $l->url(), 'minutes' => $l->minutes,
            'preview' => $l->is_preview, 'done' => $enrollment?->hasDone($l) ?? false, 'quiz' => $l->hasQuiz(),
        ])->all();
    }

    private function nextLesson(Collection $lessons, Enrollment $enrollment): ?Lesson
    {
        return $lessons->first(fn (Lesson $l) => ! $enrollment->hasDone($l)) ?? $lessons->first();
    }

    /** With "in order" on, a lesson opens only after every lesson before it is done. */
    private function reachable(Collection $lessons, Lesson $lesson, Enrollment $enrollment): bool
    {
        if (! Plugin::get()?->setting('in_order', false)) {
            return true;
        }

        foreach ($lessons as $item) {
            if ($item->id === $lesson->id) {
                return true;
            }

            if (! $enrollment->hasDone($item)) {
                return false;
            }
        }

        return true;
    }

    private function certificateUrl(string $code, ?string $locale = null): string
    {
        return Locales::url('/courses/certificate/'.$code, $locale);
    }

    private function congratulate(Enrollment $enrollment, Course $course): void
    {
        $member = $enrollment->member ?? Member::query()->find($enrollment->member_id);

        if (! $member?->email || ! Plugin::get()?->setting('completion_email', true)) {
            return;
        }

        $body = __('qalam-courses::messages.mail_done_body', ['name' => $member->name, 'course' => $course->title])
            .($enrollment->certificate_code ? "\n\n".__('qalam-courses::messages.mail_certificate', ['link' => $this->certificateUrl($enrollment->certificate_code)]) : '');

        try {
            Mail::raw($body, fn ($m) => $m->to($member->email)->subject(str_replace(["\r", "\n"], ' ', __('qalam-courses::messages.mail_done_subject', ['course' => $course->title]))));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function siteName(): string
    {
        $title = qalam_setting('general.site_title', config('app.name'));

        return (string) (is_array($title) ? ($title[app()->getLocale()] ?? reset($title)) : $title);
    }

    private function render(string $title, string $html, array $seo): Response
    {
        return app(ThemeRenderer::class)->render(['@qalam-courses/page'], [
            'courses_page' => ['title' => $title, 'html' => $html],
            'seo' => array_filter($seo, fn ($v) => $v !== null),
        ]);
    }
}
