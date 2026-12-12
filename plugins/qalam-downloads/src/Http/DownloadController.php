<?php

namespace QalamDownloads\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use QalamDownloads\Models\File;
use Symfony\Component\HttpFoundation\Response;

class DownloadController
{
    public function index(): Response
    {
        $locale = FrontendController::bootLocale();
        $plugin = app(PluginManager::class)->instance('qalam-downloads');
        abort_unless($plugin->setting('page', true), 404);
        $title = (string) $plugin->setting('title_'.$locale) ?: __('qalam-downloads::messages.title');

        return app(ThemeRenderer::class)->render(['@qalam-downloads/index'], [
            'downloads' => [
                'title' => $title,
                'list' => view('qalam-downloads::list', ['files' => File::query()->available()->orderBy('category')->orderBy('sort')->orderByDesc('id')->get()->map(fn (File $f) => $f->toCard())->all(), 'grouped' => true])->render(),
            ],
            'seo' => ['title' => $title, 'canonical' => Locales::url('/downloads', $locale)],
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        FrontendController::bootLocale();
        $file = File::query()->available()->where('slug', $slug)->first();
        abort_unless($file, 404);

        if ($file->access === 'members' && ! $this->memberAllowed($file)) {
            return redirect()->to($this->loginUrl($request));
        }

        if ($file->access === 'password' && ! hash_equals(self::unlockToken($file), (string) $request->session()->get('qalam-downloads.'.$file->id))) {
            return $this->passwordForm($file);
        }

        return $this->deliver($request, $file);
    }

    public function unlock(Request $request, string $slug): Response
    {
        FrontendController::bootLocale();
        $file = File::query()->available()->where('slug', $slug)->where('access', 'password')->first();
        abort_unless($file, 404);
        $key = 'qalam-downloads:'.$file->id.':'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 8)) {
            return $this->passwordForm($file, __('qalam-downloads::messages.too_many'));
        }

        RateLimiter::hit($key, 600);

        if (is_string($captcha = Hooks::applyFilters('captcha.verify', null, $request, 'downloads'))) {
            return $this->passwordForm($file, $captcha);
        }

        if (! $file->password || ! Hash::check((string) $request->input('password'), $file->password)) {
            return $this->passwordForm($file, __('qalam-downloads::messages.wrong_password'));
        }

        $request->session()->put('qalam-downloads.'.$file->id, self::unlockToken($file));

        return $this->deliver($request, $file);
    }

    private static function unlockToken(File $file): string
    {
        return hash('sha256', 'qalam-downloads|'.$file->id.'|'.(string) $file->password);
    }

    private function deliver(Request $request, File $file): Response
    {
        $key = 'qalam-downloads-count:'.$file->id.':'.sha1((string) $request->ip());

        if (! RateLimiter::tooManyAttempts($key, 1)) {
            RateLimiter::hit($key, 3600);
            // Atomic in SQL, so simultaneous downloads are all counted.
            File::query()->whereKey($file->id)->increment('downloads', 1, ['last_downloaded_at' => now()]);
        }

        if ($file->path && Storage::disk(File::DISK)->exists($file->path)) {
            return Storage::disk(File::DISK)->download($file->path, $file->original_name ?: basename($file->path), ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
        }

        abort_unless($file->external_url && preg_match('~^https?://~i', $file->external_url), 404);

        return redirect()->away($file->external_url);
    }

    private function memberAllowed(File $file): bool
    {
        if (! app(PluginManager::class)->isActive('qalam-memberships') || ! class_exists(\QalamMemberships\Access::class)) {
            return false;
        }

        return \QalamMemberships\Access::allows(\QalamMemberships\Access::member(), (array) $file->plan_ids);
    }

    private function loginUrl(Request $request): string
    {
        if (app(PluginManager::class)->isActive('qalam-memberships') && class_exists(\QalamMemberships\Plugin::class)) {
            $base = '/'.\QalamMemberships\Plugin::base();
            $locale = app()->getLocale();

            return \QalamMemberships\Access::member() ? Locales::url($base.'/account', $locale) : Locales::url($base.'/login', $locale).'?return='.rawurlencode('/'.$request->path());
        }

        return Locales::url('/', app()->getLocale());
    }

    private function passwordForm(File $file, ?string $error = null): Response
    {
        request()->attributes->set('qalam.no_cache', true);

        return app(ThemeRenderer::class)->render(['@qalam-downloads/password'], [
            'file' => $file->toCard() + ['action' => Locales::url('/download/'.rawurlencode($file->slug))],
            'form' => ['csrf' => csrf_token(), 'error' => $error, 'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'downloads'), 'label' => __('qalam-downloads::messages.password'), 'button' => __('qalam-downloads::messages.download'), 'intro' => __('qalam-downloads::messages.password_intro')],
            'seo' => ['title' => $file->title, 'noindex' => true],
        ], $error ? 422 : 200);
    }
}
