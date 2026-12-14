<?php

namespace QalamPush\Http;

use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use QalamPush\Models\Subscription;

class PushController
{
    public const PER_DAY = 2000;

    public function worker(): Response
    {
        return response(view('qalam-push::worker')->render(), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache, max-age=0',
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');
        $p256dh = (string) $request->input('keys.p256dh');
        $auth = (string) $request->input('keys.auth');

        if (! Subscription::validEndpoint($endpoint) || ! Subscription::validKeys($p256dh, $auth)) {
            return response()->json(['ok' => false], 422);
        }

        $hash = Subscription::hash($endpoint);

        if (! Subscription::query()->where('endpoint_hash', $hash)->exists()) {
            if (RateLimiter::tooManyAttempts('qalam-push:day', self::PER_DAY) || RateLimiter::tooManyAttempts('qalam-push:'.sha1((string) $request->ip()), 10)) {
                return response()->json(['ok' => false], 429);
            }

            RateLimiter::hit('qalam-push:day', 86400);
            RateLimiter::hit('qalam-push:'.sha1((string) $request->ip()), 3600);
        }

        $locale = (string) $request->input('locale');

        Subscription::query()->updateOrCreate(['endpoint_hash' => $hash], [
            'endpoint' => $endpoint,
            'p256dh' => $p256dh,
            'auth' => $auth,
            'locale' => Locales::isEnabled($locale) ? $locale : null,
            'failures' => 0,
        ]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        Subscription::query()->where('endpoint_hash', Subscription::hash((string) $request->input('endpoint')))->delete();

        return response()->json(['ok' => true]);
    }
}
