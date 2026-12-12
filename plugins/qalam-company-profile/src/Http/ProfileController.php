<?php

namespace QalamCompanyProfile\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use QalamCompanyProfile\Config;
use QalamCompanyProfile\Profile;
use Symfony\Component\HttpFoundation\Response;

class ProfileController
{
    public function show(Request $request): Response
    {
        $profile = Profile::current();
        $access = (string) $profile->config('access');
        $staff = (bool) $request->user()?->can('access admin');

        // A preview from the admin works even while the profile is switched off or private.
        $preview = $request->boolean('preview') && $request->user()?->can('settings.manage');

        if (! $preview && $access === 'off') {
            abort(404);
        }

        if (! $preview && $access === 'users' && ! $staff) {
            return redirect()->guest(route('filament.admin.auth.login'));
        }

        App::setLocale($profile->locale());

        return response()->view('qalam-company-profile::book', [
            'profile' => $profile,
            'meta' => $profile->meta(),
            'sections' => $profile->sections(),
            'pages' => $profile->pages(),
            'colors' => $profile->colors(),
            'font' => $profile->font(),
            'orientation' => $profile->orientation(),
            'design' => $profile->design(),
            'dir' => $profile->dir(),
            'locale' => $profile->locale(),
            'autoprint' => $request->boolean('print'),
            'pdfFrame' => $request->boolean('pdf'),
        ])->header('X-Robots-Tag', $access === 'public' && ! $request->boolean('pdf') ? 'all' : 'noindex');
    }

    /**
     * The page-capture library the PDF download uses, served from the plugin so no outside host is involved.
     */
    public function capture(): Response
    {
        return response()->file(dirname(__DIR__, 2).'/resources/js/modern-screenshot.js', [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
