<?php

namespace QalamJobs;

use App\Core\Privacy\PersonalData;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use Illuminate\Console\Scheduling\Schedule;
use QalamJobs\Blocks\JobsBlock;
use QalamJobs\Filament\Resources\Applications\ApplicationResource;
use QalamJobs\Filament\Resources\Jobs\JobResource;
use QalamJobs\Http\JobController;
use QalamJobs\Models\Application;
use QalamJobs\Models\Job;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-jobs' => [
                'label' => fn () => __('qalam-jobs::messages.privacy_label'),
                'model' => Application::class,
                'email' => 'email',
                'export' => ['name', 'email', 'phone', 'link', 'cover', 'cv_name', 'status', 'created_at'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/jobs' || str_starts_with($path, '/jobs/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $this->notFound($request));
        Hooks::filter('content.blocks', fn (string $html) => $this->expand($html), 25);
        Hooks::filter('sitemap.urls', fn (array $urls) => array_merge($urls, self::sitemap()));
    }

    public function adminResources(): array
    {
        return [JobResource::class, ApplicationResource::class];
    }

    public function editorBlocks(): array
    {
        return [JobsBlock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(function () {
            $days = (int) $this->setting('keep_days', 365);

            if ($days > 0) {
                Application::query()->where('created_at', '<', now()->subDays($days))->chunkById(200, fn ($rows) => $rows->each->delete());
            }
        })->daily()->name('qalam-jobs:prune')->withoutOverlapping();
    }

    private function notFound($request): mixed
    {
        if (! $request || Locales::fromRequest($request) === null) {
            return null;
        }

        $path = Locales::strip($request->path());

        if ($path === '/jobs') {
            return app(JobController::class)->index($request);
        }

        if (preg_match('~^/jobs/([^/]+)$~u', $path, $m)) {
            return Job::query()->where('slug', rawurldecode($m[1]))->where('is_active', true)->exists() ? app(JobController::class)->show(rawurldecode($m[1])) : null;
        }

        return null;
    }

    public static function sitemap(): array
    {
        $jobs = Job::query()->open()->get(['slug', 'updated_at']);

        if ($jobs->isEmpty()) {
            return [];
        }

        return self::inEveryLanguage(array_merge(
            [[fn (string $locale) => Locales::url('/jobs', $locale), $jobs->max('updated_at')]],
            $jobs->map(fn (Job $job) => [fn (string $locale) => $job->url($locale), $job->updated_at])->all(),
        ));
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-jobs=')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-jobs="([^"]*)"[^>]*></div>~u', function (array $m) {
            $department = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $jobs = Job::query()->open()->when($department !== '', fn ($q) => $q->where('department', $department))->orderBy('sort')->orderByDesc('id')->limit(20)->get();

            return view('qalam-jobs::list', ['jobs' => $jobs->map(fn (Job $job) => $job->toCard())->all(), 'embedded' => true, 'all' => Locales::url('/jobs')])->render();
        }, $html);
    }

    private static function inEveryLanguage(array $entries): array
    {
        $urls = [];

        foreach ($entries as [$address, $lastmod]) {
            $alternates = [];

            foreach (Locales::enabled() as $locale) {
                $alternates[$locale] = $address($locale);
            }

            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'lastmod' => $lastmod, 'alternates' => $alternates];
            }
        }

        return $urls;
    }
}
