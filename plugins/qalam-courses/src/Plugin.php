<?php

namespace QalamCourses;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Plugins\PluginManager;
use App\Support\Locales;
use QalamCourses\Filament\Resources\Courses\CourseResource;
use QalamCourses\Filament\Resources\Enrollments\EnrollmentResource;
use QalamCourses\Http\CourseController;
use QalamCourses\Models\Course;
use Throwable;

class Plugin extends BasePlugin
{
    public static function get(): ?self
    {
        $plugin = app(PluginManager::class)->instance('qalam-courses');

        return $plugin instanceof self ? $plugin : null;
    }

    public function register(): void
    {
        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/courses' || str_starts_with($path, '/courses/'));
        Hooks::filter('sitemap.urls', fn (array $urls) => array_merge($urls, $this->sitemap()));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $this->notFound($request));
    }

    private function notFound($request): mixed
    {
        if (! $request || Locales::fromRequest($request) === null) {
            return null;
        }

        $path = Locales::strip($request->path());

        if ($path === '/courses') {
            return app(CourseController::class)->index();
        }

        if (preg_match('~^/courses/certificate/(C-[A-Z0-9]{10})$~', $path, $m)) {
            return app(CourseController::class)->certificate($m[1]);
        }

        if (preg_match('~^/courses/([^/]+)$~u', $path, $m) && Course::query()->visible()->where('slug', rawurldecode($m[1]))->exists()) {
            return app(CourseController::class)->show($request, rawurldecode($m[1]));
        }

        return null;
    }

    public function adminResources(): array
    {
        return [CourseResource::class, EnrollmentResource::class];
    }

    public function sitemap(): array
    {
        try {
            $entries = [[fn (string $locale) => Locales::url('/courses', $locale), null]];

            foreach (Course::query()->visible()->get(['slug', 'updated_at']) as $course) {
                $entries[] = [fn (string $locale) => $course->url($locale), $course->updated_at?->toAtomString()];
            }

            return self::inEveryLanguage($entries);
        } catch (Throwable) {
            return [];
        }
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
