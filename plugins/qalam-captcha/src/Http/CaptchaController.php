<?php

namespace QalamCaptcha\Http;

use App\Plugins\PluginManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use QalamCaptcha\Plugin;
use QalamCaptcha\Providers\LocalProvider;

class CaptchaController
{
    public function script(): Response
    {
        return response((string) file_get_contents($this->plugin()->path('resources/captcha.js')), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function challenge(): JsonResponse
    {
        $provider = $this->plugin()->captcha()->provider();

        abort_unless($provider instanceof LocalProvider, 404);

        return response()->json($provider->challenge(), 200, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function plugin(): Plugin
    {
        /** @var Plugin */
        return app(PluginManager::class)->instance('qalam-captcha');
    }
}
