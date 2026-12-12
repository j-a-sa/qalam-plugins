<?php

namespace QalamNewsletter\Http;

use App\Plugins\PluginManager;
use Illuminate\Http\Request;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Plugin;
use QalamNewsletter\Tracking;
use Symfony\Component\HttpFoundation\Response;

class TrackingController
{
    public function open(Request $request, string $kind, int $ref, int $subscriber, string $signature): Response
    {
        $this->quiet($request);

        if (! Tracking::verify($signature, 'open', $kind, $ref, $subscriber)) {
            abort(404);
        }

        if ($this->recording() && ! Tracking::automated($request) && Subscriber::query()->whereKey($subscriber)->exists()) {
            Tracking::recordOpen($kind, $ref, $subscriber);
        }

        return response(Tracking::GIF, 200, [
            'Content-Type' => 'image/gif',
            'Content-Length' => (string) strlen(Tracking::GIF),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function click(Request $request, string $kind, int $ref, int $subscriber, string $signature): Response
    {
        $this->quiet($request);
        $url = $request->query('u');

        if (! is_string($url) || ! Tracking::trackable($url) || ! Tracking::verify($signature, 'click', $kind, $ref, $subscriber, $url)) {
            abort(404);
        }

        if ($this->recording() && ! Tracking::automated($request) && Subscriber::query()->whereKey($subscriber)->exists()) {
            Tracking::recordClick($kind, $ref, $subscriber, $url);
        }

        return response('', 302, [
            'Location' => $url,
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function quiet(Request $request): void
    {
        $request->attributes->set('qalam.sensitive', true);
        $request->attributes->set('qalam.no_cache', true);
    }

    private function recording(): bool
    {
        $plugin = app(PluginManager::class)->instance('qalam-newsletter');

        return $plugin instanceof Plugin && Tracking::enabled($plugin);
    }
}
