<?php

namespace QalamAds\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use QalamAds\Models\Ad;

class AdController
{
    public function click(Request $request, int $id): RedirectResponse
    {
        $ad = Ad::query()->live()->find($id);

        if (! $ad || ! filter_var($ad->link, FILTER_VALIDATE_URL) || ! preg_match('~^https?://~i', (string) $ad->link)) {
            return redirect()->to(url('/'));
        }

        $key = 'qalam-ads-click:'.$id.':'.sha1((string) $request->ip());

        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 3600);
            Ad::query()->whereKey($id)->increment('clicks');
        }

        return redirect()->away($ad->link, 302)->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function impressions(Request $request): JsonResponse
    {
        $key = 'qalam-ads-seen:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 120)) {
            return response()->json(['ok' => false], 429);
        }

        RateLimiter::hit($key, 60);
        $payload = json_decode((string) $request->getContent(), true);
        $ids = array_slice(array_unique(array_filter(array_map('intval', (array) ($payload['ids'] ?? $request->input('ids', []))))), 0, 10);

        if ($ids !== []) {
            Ad::query()->live()->whereKey($ids)->increment('impressions');
        }

        return response()->json(['ok' => true]);
    }
}
