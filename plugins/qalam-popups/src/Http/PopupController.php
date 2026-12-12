<?php

namespace QalamPopups\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\PluginManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use QalamPopups\Models\Lead;
use QalamPopups\Models\Popup;
use Throwable;

class PopupController
{
    public const MAIL_KEY = 'qalam-popups-mail:';

    public function event(Request $request): JsonResponse
    {
        $key = 'qalam-popups-event:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 60)) {
            return response()->json(['ok' => false], 429);
        }

        RateLimiter::hit($key, 60);
        $payload = json_decode((string) $request->getContent(), true) ?: $request->all();
        $type = ($payload['type'] ?? '') === 'convert' ? 'conversions' : 'views';
        $id = (int) ($payload['id'] ?? 0);
        $once = 'qalam-popups-counted:'.sha1($request->ip().'|'.$id.'|'.$type.'|'.now()->toDateString());

        if ($id > 0 && \Illuminate\Support\Facades\Cache::add($once, 1, now()->addDay())) {
            Popup::query()->live()->whereKey($id)->increment($type);
        }

        return response()->json(['ok' => true]);
    }

    public function lead(Request $request): JsonResponse
    {
        FrontendController::bootLocale();
        $locale = in_array($request->input('locale'), array_keys((array) config('qalam.locales')), true) ? $request->input('locale') : app()->getLocale();
        app()->setLocale($locale);
        $key = 'qalam-popups-lead:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['ok' => false, 'message' => __('qalam-popups::messages.too_many')], 429);
        }

        RateLimiter::hit($key, 60);
        $popup = Popup::query()->live()->find((int) $request->input('popup'));
        $email = mb_strtolower(trim((string) $request->input('email')));

        if (filled($request->input('_website'))) {
            return response()->json(['ok' => true]);
        }

        if (is_string($captcha = \App\Plugins\Hooks::applyFilters('captcha.verify', null, $request, 'popups'))) {
            return response()->json(['ok' => false, 'message' => $captcha], 422);
        }

        if (! $popup || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 160) {
            return response()->json(['ok' => false, 'message' => __('qalam-popups::messages.invalid_email')], 422);
        }

        Lead::query()->create([
            'popup_id' => $popup->id,
            'email' => $email,
            'name' => mb_substr(trim(strip_tags((string) $request->input('name'))), 0, 120) ?: null,
            'page' => mb_substr((string) $request->input('page'), 0, 500) ?: null,
            'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
            'created_at' => now(),
        ]);

        Popup::query()->whereKey($popup->id)->increment('conversions');
        $this->subscribe($email, $locale);

        return response()->json(['ok' => true, 'message' => $popup->text('success', $locale) ?: __('qalam-popups::messages.thanks')]);
    }

    private function subscribe(string $email, string $locale): void
    {
        if (! app(PluginManager::class)->isActive('qalam-newsletter') || ! class_exists(\QalamNewsletter\Models\Subscriber::class)) {
            return;
        }

        try {
            $plugin = app(PluginManager::class)->instance('qalam-newsletter');
            $subscriber = \QalamNewsletter\Models\Subscriber::query()->firstOrNew(['email' => $email]);

            if ($subscriber->exists && in_array($subscriber->status, [\QalamNewsletter\Models\Subscriber::ACTIVE, \QalamNewsletter\Models\Subscriber::UNSUBSCRIBED], true)) {
                return;
            }

            // One confirmation mail per address per hour, whatever IP asks for it, so the
            // form cannot be used to flood someone's inbox from many addresses.
            $mailKey = self::MAIL_KEY.sha1($email);

            if (RateLimiter::tooManyAttempts($mailKey, 1)) {
                return;
            }

            RateLimiter::hit($mailKey, 3600);

            $subscriber->fill(['locale' => $locale, 'source' => $subscriber->source ?: 'popup', 'status' => \QalamNewsletter\Models\Subscriber::PENDING])->save();

            if ($plugin->setting('double_optin', true)) {
                (new \QalamNewsletter\Mailer($plugin))->confirm($subscriber);
            } else {
                $subscriber->activate();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
