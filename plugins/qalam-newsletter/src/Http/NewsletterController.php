<?php

namespace QalamNewsletter\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use QalamNewsletter\Mailer;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Plugin;
use QalamNewsletter\Signup;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class NewsletterController
{
    public function subscribe(Request $request): Response
    {
        FrontendController::bootLocale();
        $locale = in_array($request->input('locale'), array_keys((array) config('qalam.locales')), true) ? $request->input('locale') : app()->getLocale();
        app()->setLocale($locale);
        $plugin = $this->plugin();
        $t = fn (string $key) => __('qalam-newsletter::messages.'.$key);

        $key = 'qalam-newsletter:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->answer($request, false, $t('too_many'), 429);
        }

        RateLimiter::hit($key, 60);
        $email = mb_strtolower(trim((string) $request->input('email')));

        if (! \App\Core\Security\AntiBot::passes($request, 2)) {
            return $this->answer($request, true, $t($plugin->setting('double_optin', true) ? 'check_inbox' : 'subscribed'));
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 160) {
            return $this->answer($request, false, $t('invalid_email'), 422);
        }

        if (is_string($captcha = Hooks::applyFilters('captcha.verify', null, $request, 'newsletter'))) {
            return $this->answer($request, false, $captcha, 422);
        }

        $tagIds = Signup::verifiedTagIds($request->input('tags'), $request->input('tags_sig'));
        $subscriber = Subscriber::query()->firstOrNew(['email' => $email]);
        $subscriber->fill([
            'name' => $subscriber->name ?: (mb_substr(trim(strip_tags((string) $request->input('name'))), 0, 120) ?: null),
            'locale' => $subscriber->exists ? $subscriber->locale : $locale,
            'source' => $subscriber->source ?: (mb_substr((string) $request->input('source'), 0, 120) ?: null),
            'ip_hash' => $subscriber->exists ? $subscriber->ip_hash : hash('sha256', (string) $request->ip().config('app.key')),
        ]);

        if ($subscriber->status === Subscriber::ACTIVE) {
            $subscriber->save();

            return $this->answer($request, true, $t('subscribed'));
        }

        $unsubscribed = $subscriber->exists && $subscriber->status === Subscriber::UNSUBSCRIBED;

        if (! $unsubscribed && ! $plugin->setting('double_optin', true)) {
            $subscriber->status = Subscriber::PENDING;
            $subscriber->save();
            $this->tag($subscriber, $tagIds);
            $subscriber->activate();

            return $this->answer($request, true, $t('subscribed'));
        }

        if (! $unsubscribed) {
            $subscriber->status = Subscriber::PENDING;
        }

        $subscriber->save();

        if (! $unsubscribed) {
            $this->tag($subscriber, $tagIds);
        }

        // One confirmation email per address every 10 minutes, so the form cannot be used to flood an inbox.
        if (! Cache::add('qalam-newsletter:confirm:'.sha1($email), 1, now()->addMinutes(10))) {
            return $this->answer($request, true, $t('check_inbox'));
        }

        try {
            (new Mailer($plugin))->confirm($subscriber);
        } catch (Throwable $e) {
            report($e);
            Cache::forget('qalam-newsletter:confirm:'.sha1($email));

            return $this->answer($request, false, $t('mail_failed'), 503);
        }

        return $this->answer($request, true, $t('check_inbox'));
    }

    public function confirmForm(string $token): Response
    {
        $subscriber = $this->find($token);

        if (! $subscriber) {
            return $this->page('invalid_title', 'invalid_text', 404);
        }

        if ($subscriber->status === Subscriber::ACTIVE) {
            return $this->page('confirmed_title', 'confirmed_text');
        }

        return $this->page('confirm_heading', 'confirm_page_text', 200, $subscriber->confirmUrl(), $subscriber->email, 'confirm_button');
    }

    public function confirm(string $token): Response
    {
        $subscriber = $this->find($token);

        if (! $subscriber) {
            return $this->page('invalid_title', 'invalid_text', 404);
        }

        $subscriber->activate();

        return $this->page('confirmed_title', 'confirmed_text');
    }

    public function unsubscribeForm(string $token): Response
    {
        $subscriber = $this->find($token);

        if (! $subscriber) {
            return $this->page('invalid_title', 'invalid_text', 404);
        }

        if ($subscriber->status === Subscriber::UNSUBSCRIBED) {
            return $this->page('unsubscribed_title', 'unsubscribed_text');
        }

        return $this->page('unsubscribe_title', 'unsubscribe_text', 200, $subscriber->unsubscribeUrl(), $subscriber->email);
    }

    public function unsubscribe(Request $request, string $token): Response
    {
        $subscriber = $this->find($token);

        if (! $subscriber) {
            return $this->page('invalid_title', 'invalid_text', 404);
        }

        $subscriber->unsubscribe();

        return $request->has('List-Unsubscribe') ? response('', 200) : $this->page('unsubscribed_title', 'unsubscribed_text');
    }

    private function tag(Subscriber $subscriber, array $tagIds): void
    {
        if ($tagIds !== []) {
            $subscriber->tags()->syncWithoutDetaching($tagIds);
        }
    }

    private function plugin(): Plugin
    {
        return app(PluginManager::class)->instance('qalam-newsletter');
    }

    private function find(string $token): ?Subscriber
    {
        // Confirm/unsubscribe URLs carry the subscriber's secret token: no analytics, no Referer.
        request()->attributes->set('qalam.sensitive', true);
        $subscriber = strlen($token) >= 32 ? Subscriber::query()->where('token', $token)->first() : null;

        if ($subscriber) {
            app()->setLocale($subscriber->locale ?: app()->getLocale());
        } else {
            FrontendController::bootLocale();
        }

        return $subscriber;
    }

    private function answer(Request $request, bool $ok, string $message, int $status = 200): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $message], $status);
        }

        return $this->render(__('qalam-newsletter::messages.form_title'), $message, $status);
    }

    private function page(string $title, string $text, int $status = 200, ?string $form = null, ?string $email = null, string $button = 'unsubscribe_button'): Response
    {
        return $this->render(__('qalam-newsletter::messages.'.$title), __('qalam-newsletter::messages.'.$text, ['email' => (string) $email]), $status, $form, __('qalam-newsletter::messages.'.$button));
    }

    private function render(string $title, string $text, int $status = 200, ?string $form = null, ?string $button = null): Response
    {
        request()->attributes->set('qalam.no_cache', true);

        $response = app(ThemeRenderer::class)->render(['@qalam-newsletter/message'], [
            'message' => [
                'title' => $title,
                'text' => $text,
                'form' => $form,
                'button' => $button ?? __('qalam-newsletter::messages.unsubscribe_button'),
                'home' => __('qalam-newsletter::messages.home'),
            ],
            'seo' => ['title' => $title, 'noindex' => true],
        ], $status);

        if (request()->attributes->get('qalam.sensitive')) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }

        return $response;
    }
}
