<?php

namespace QalamJobs\Http;

use App\Core\Security\AntiBot;
use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use QalamJobs\Mailer;
use QalamJobs\Models\Application;
use QalamJobs\Models\Job;
use Symfony\Component\HttpFoundation\Response;

class JobController
{
    public const CV_TYPES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/CDFV2', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];

    public const CV_MAX_KB = 5120;

    public const CVS_PER_DAY = 200;

    public function index(Request $request): Response
    {
        $locale = FrontendController::bootLocale();
        $plugin = $this->plugin();
        $title = (string) $plugin->setting('title_'.$locale) ?: __('qalam-jobs::messages.page_title');
        $department = qalam_query_string('department');
        $type = qalam_query_string('type');

        $jobs = Job::query()->open()
            ->when($department !== '', fn ($q) => $q->where('department', $department))
            ->when(in_array($type, Job::TYPES, true), fn ($q) => $q->where('type', $type))
            ->orderBy('sort')->orderByDesc('id')->get();

        return app(ThemeRenderer::class)->render(['@qalam-jobs/index'], [
            'jobs' => [
                'title' => $title,
                'intro' => (string) $plugin->setting('intro_'.$locale),
                'list' => view('qalam-jobs::list', [
                    'jobs' => $jobs->map(fn (Job $job) => $job->toCard())->all(),
                    'departments' => Job::departments(),
                    'types' => collect(Job::TYPES)->mapWithKeys(fn ($t) => [$t => __('qalam-jobs::messages.type_'.$t)])->all(),
                    'department' => $department,
                    'type' => $type,
                    'action' => Locales::url('/jobs', $locale),
                ])->render(),
            ],
            'seo' => ['title' => $title, 'description' => Str::limit((string) $plugin->setting('intro_'.$locale), 160), 'canonical' => Locales::url('/jobs', $locale), 'noindex' => $department !== '' || $type !== ''],
        ]);
    }

    public function show(string $slug): Response
    {
        $locale = FrontendController::bootLocale();
        $job = Job::query()->where('slug', $slug)->where('is_active', true)->first();
        abort_unless($job, 404);
        $applied = request()->query('applied') === '1';

        return app(ThemeRenderer::class)->render(['@qalam-jobs/show'], [
            'job' => [
                'title' => $job->title,
                'html' => view('qalam-jobs::show', [
                    'job' => $job->toCard() + ['open' => $job->isOpen(), 'description' => $job->descriptionHtml()],
                    'schema' => $job->isOpen() ? json_encode($job->schema(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) : null,
                    'applied' => $applied,
                    'back' => Locales::url('/jobs', $locale),
                    'action' => route('qalam-jobs.apply', $job->slug),
                    'token' => AntiBot::token(),
                    'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'forms'),
                    'locale' => $locale,
                ])->render(),
            ],
            'seo' => ['title' => $job->title, 'description' => Str::limit((string) ($job->summary ?: qalam_plain_text($job->descriptionHtml())), 160), 'canonical' => $job->url($locale), 'noindex' => ! $job->isOpen()],
        ]);
    }

    public function apply(Request $request, string $slug): Response
    {
        FrontendController::bootLocale();
        $locale = $request->input('_locale');

        if (is_string($locale) && $locale !== '' && Locales::isEnabled($locale)) {
            app()->setLocale($locale);
        }

        $job = Job::query()->where('slug', $slug)->first();

        if (! $job || ! $job->isOpen()) {
            return $this->fail($request, __('qalam-jobs::messages.closed'), 410);
        }

        $key = 'qalam-jobs:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return $this->fail($request, __('qalam-jobs::messages.too_many'), 429);
        }

        RateLimiter::hit($key, 600);

        if (! AntiBot::passes($request, (int) $this->plugin()->setting('min_seconds', 5))) {
            return $this->succeed($request, $job);
        }

        $captcha = Hooks::applyFilters('captcha.verify', null, $request, 'forms');

        if (is_string($captcha)) {
            return $this->fail($request, $captcha, 422);
        }

        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_substr((string) $request->input('name'), 0, 150)));
        $email = trim(mb_substr((string) $request->input('email'), 0, 190));
        $phone = trim(mb_substr((string) $request->input('phone'), 0, 30));
        $link = trim(mb_substr((string) $request->input('link'), 0, 300));
        $cover = trim(mb_substr((string) $request->input('cover'), 0, 5000));
        $cv = $request->file('cv');
        $errors = [];

        if ($name === '') {
            $errors[] = __('qalam-jobs::messages.need_name');
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = __('qalam-jobs::messages.need_email');
        }

        if ($phone !== '' && ! preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) {
            $errors[] = __('qalam-jobs::messages.bad_phone');
        }

        if ($link !== '' && ! preg_match('~^https?://[^\s]+$~i', $link)) {
            $errors[] = __('qalam-jobs::messages.bad_link');
        }

        if (! $cv instanceof UploadedFile) {
            $errors[] = __('qalam-jobs::messages.need_cv');
        } elseif (! self::acceptableCv($cv)) {
            $errors[] = __('qalam-jobs::messages.bad_cv', ['size' => (int) (self::CV_MAX_KB / 1024)]);
        }

        if ($errors !== []) {
            return $this->fail($request, implode(' ', $errors), 422);
        }

        $verdict = Hooks::applyFilters('spam.check', null, [
            'context' => 'forms', 'scope' => 'qalam-jobs', 'text' => array_values(array_filter([$cover, $link])),
            'name' => $name, 'email' => $email, 'ip' => (string) $request->ip(), 'user_agent' => (string) $request->userAgent(), 'hold' => false,
        ]);

        if (is_array($verdict) && ! empty($verdict['spam'])) {
            return $this->fail($request, (string) ($verdict['message'] ?? __('qalam-jobs::messages.failed')), 422);
        }

        if (! $this->roomForCv((int) $cv->getSize())) {
            return $this->fail($request, __('qalam-jobs::messages.too_many'), 429);
        }

        $path = $cv->storeAs('qalam-jobs/'.now()->format('Y/m'), Str::random(40).'.'.strtolower($cv->getClientOriginalExtension()), Application::DISK);

        $application = DB::transaction(function () use ($job, $name, $email, $phone, $link, $cover, $path, $cv, $request) {
            $application = Application::query()->create([
                'job_id' => $job->id, 'name' => $name, 'email' => $email, 'phone' => $phone ?: null, 'link' => $link ?: null,
                'cover' => $cover ?: null, 'cv_path' => $path, 'cv_name' => self::fileName($cv),
                'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')), 'locale' => app()->getLocale(),
            ]);
            Job::query()->whereKey($job->id)->increment('applications_count');

            return $application;
        });

        Mailer::received($application);
        Hooks::doAction('qalam-jobs.applied', $job, $application);

        return $this->succeed($request, $job);
    }

    /** A CV, for staff who may read applications. */
    public function cv(int $application): Response
    {
        abort_unless(auth()->user()?->can('customers.manage'), 403);
        $record = Application::query()->findOrFail($application);
        abort_unless($record->cv_path && str_starts_with($record->cv_path, 'qalam-jobs/') && ! str_contains($record->cv_path, '..') && Storage::disk(Application::DISK)->exists($record->cv_path), 404);

        return Storage::disk(Application::DISK)->download($record->cv_path, (string) ($record->cv_name ?: basename($record->cv_path)), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public static function acceptableCv(UploadedFile $file): bool
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! $file->isValid() || ! isset(self::CV_TYPES[$extension]) || $file->getSize() === 0 || $file->getSize() > self::CV_MAX_KB * 1024) {
            return false;
        }

        return in_array((string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()), self::CV_TYPES[$extension], true);
    }

    public static function fileName(UploadedFile $file): string
    {
        $name = preg_replace('/[^\pL\pN ._()\-]+/u', '_', basename($file->getClientOriginalName())) ?? 'cv';

        return mb_substr(trim($name, ' ._') ?: 'cv', 0, 150);
    }

    /** At most CVS_PER_DAY files a day in all, so nobody can fill the disk. */
    private function roomForCv(int $size): bool
    {
        $day = 'qalam-jobs-cvs:'.now()->format('Ymd');
        Cache::add($day, 0, 86400);

        if ((int) Cache::increment($day) > self::CVS_PER_DAY) {
            Cache::decrement($day);

            return false;
        }

        return $size > 0;
    }

    private function plugin(): \App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-jobs');
    }

    private function succeed(Request $request, Job $job): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => __('qalam-jobs::messages.applied')]);
        }

        return redirect()->to($job->url().'?applied=1#apply');
    }

    private function fail(Request $request, string $message, int $status): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], $status);
        }

        $back = url()->previous() ?: url('/jobs');

        return response('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><body style="font-family:system-ui;max-width:560px;margin:3rem auto;padding:0 1rem" dir="'.qalam_dir().'"><p>'.e($message).'</p><p><a href="'.e(str_starts_with($back, url('/')) ? $back : url('/jobs')).'">'.e(__('qalam-jobs::messages.back')).'</a></p>', $status);
    }
}
