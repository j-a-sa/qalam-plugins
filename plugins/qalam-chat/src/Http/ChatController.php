<?php

namespace QalamChat\Http;

use App\Http\Controllers\FrontendController;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use QalamChat\Models\Conversation;
use QalamChat\Plugin;
use QalamChat\Responder;
use Throwable;

class ChatController
{
    /** Team notification emails per visitor IP per hour. */
    private const MAIL_PER_IP_HOUR = 3;

    /** Team notification emails for the whole site per hour. */
    private const MAIL_PER_HOUR = 30;

    private function plugin(): Plugin
    {
        return app(PluginManager::class)->instance('qalam-chat');
    }

    private function locale(Request $request): string
    {
        FrontendController::bootLocale();
        $locale = in_array($request->input('locale'), array_keys((array) config('qalam.locales')), true) ? $request->input('locale') : app()->getLocale();
        app()->setLocale($locale);

        return $locale;
    }

    private function conversation(Request $request): ?Conversation
    {
        $token = (string) $request->input('token');

        return strlen($token) === 40 ? Conversation::query()->where('token', $token)->first() : null;
    }

    public function send(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        $key = 'qalam-chat:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 12)) {
            return response()->json(['ok' => false, 'message' => __('qalam-chat::messages.too_many')], 429);
        }

        RateLimiter::hit($key, 60);
        $text = trim(strip_tags((string) $request->input('message')));

        if ($text === '' || mb_strlen($text) > 1000) {
            return response()->json(['ok' => false, 'message' => __('qalam-chat::messages.invalid')], 422);
        }

        $conversation = $this->conversation($request) ?? Conversation::query()->create([
            'locale' => $locale,
            'status' => 'bot',
            'page' => mb_substr((string) $request->input('page'), 0, 500) ?: null,
            'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
        ]);

        if ($conversation->messages()->count() >= 80) {
            return response()->json(['ok' => false, 'message' => __('qalam-chat::messages.too_long')], 422);
        }

        $visitor = $conversation->add('visitor', $text);
        $replies = [];

        if (in_array($conversation->status, ['bot', 'closed'], true)) {
            $responder = new Responder($this->plugin());
            $allowAi = ! $responder->usesAi() || $this->reserveAiReply((string) $request->ip());
            $answer = $responder->answer($conversation->fresh(), $text, $allowAi);
            $replies[] = $conversation->add('bot', $answer['body'], $answer['sources'])->toClient();

            if (! empty($answer['handoff'])) {
                $replies[count($replies) - 1]['handoff'] = true;
            }

            if ($conversation->status !== 'bot') {
                $conversation->forceFill(['status' => 'bot'])->save();
            }
        } else {
            if ($conversation->status === 'answered') {
                $conversation->forceFill(['status' => 'waiting'])->save();
            }

            $this->notify($conversation, $text);
        }

        return response()->json(['ok' => true, 'token' => $conversation->token, 'last' => $visitor->id, 'replies' => $replies]);
    }

    public function poll(Request $request): JsonResponse
    {
        $conversation = $this->conversation($request);

        if (! $conversation) {
            return response()->json(['ok' => false], 404);
        }

        $messages = $conversation->messages()->where('id', '>', (int) $request->input('after'))->where('role', 'staff')->get();

        return response()->json(['ok' => true, 'status' => $conversation->status, 'messages' => $messages->map->toClient()->values()->all()]);
    }

    public function handoff(Request $request): JsonResponse
    {
        $this->locale($request);
        $conversation = $this->conversation($request);
        $name = trim(strip_tags((string) $request->input('name')));
        $contact = trim(strip_tags((string) $request->input('contact')));

        if (! $conversation || mb_strlen($name) < 2 || ! (filter_var($contact, FILTER_VALIDATE_EMAIL) || preg_match('/^\+?[0-9\s\-]{9,20}$/', $contact))) {
            return response()->json(['ok' => false, 'message' => __('qalam-chat::messages.invalid_contact')], 422);
        }

        if (is_string($captcha = \App\Plugins\Hooks::applyFilters('captcha.verify', null, $request, 'chat'))) {
            return response()->json(['ok' => false, 'message' => $captcha], 422);
        }

        $conversation->forceFill(['name' => mb_substr($name, 0, 120), 'contact' => mb_substr($contact, 0, 160), 'status' => 'waiting'])->save();
        $conversation->add('system', __('qalam-chat::messages.handoff_note', ['name' => $name, 'contact' => $contact]));
        $this->notify($conversation, (string) $conversation->messages()->where('role', 'visitor')->latest('id')->value('body'));
        \App\Plugins\Hooks::doAction('qalam-chat.handoff', $conversation);

        return response()->json(['ok' => true, 'message' => __('qalam-chat::messages.handoff_done')]);
    }

    /**
     * Counts one AI reply against the site-wide and per-IP daily budgets. Returns false (and
     * counts nothing) when either is used up, so the visitor gets the FAQ/team fallback.
     */
    private function reserveAiReply(string $ip): bool
    {
        $day = now()->format('Ymd');
        $budgets = [
            'qalam-chat:ai:'.$day => max(0, (int) $this->plugin()->setting('ai_daily_limit', 300)),
            'qalam-chat:ai-ip:'.$day.':'.sha1($ip) => max(0, (int) $this->plugin()->setting('ai_ip_daily_limit', 30)),
        ];

        return $this->reserve($budgets, now()->addDay());
    }

    /**
     * Atomically counts one use against every budget (0 = unlimited). If any budget is
     * exceeded, the counts taken by this call are given back and false is returned, so
     * simultaneous requests cannot overshoot.
     *
     * @param  array<string, int>  $budgets
     */
    private function reserve(array $budgets, \DateTimeInterface $ttl): bool
    {
        $taken = [];

        foreach ($budgets as $key => $limit) {
            if ($limit <= 0) {
                continue;
            }

            Cache::add($key, 0, $ttl);
            $taken[] = $key;

            if ((int) Cache::increment($key) > $limit) {
                foreach ($taken as $k) {
                    Cache::decrement($k);
                }

                return false;
            }
        }

        return true;
    }

    private function notify(Conversation $conversation, string $text): void
    {
        // At most one email per conversation every 15 minutes; later messages are in the dashboard.
        if (! Cache::add('qalam-chat:notified:'.$conversation->id, 1, now()->addMinutes(15))) {
            return;
        }

        // Visitors can open new conversations freely, so team emails also have per-visitor and
        // site-wide hourly budgets. Conversations over the budget still appear in the dashboard.
        $hour = now()->format('YmdH');

        if (! $this->reserve([
            'qalam-chat:mail-ip:'.$hour.':'.sha1((string) request()->ip()) => self::MAIL_PER_IP_HOUR,
            'qalam-chat:mail:'.$hour => self::MAIL_PER_HOUR,
        ], now()->addHours(2))) {
            return;
        }

        $custom = trim((string) $this->plugin()->setting('notify_email', ''));
        $to = filter_var($custom, FILTER_VALIDATE_EMAIL) ? [$custom] : User::role('admin')->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();

        if ($to === []) {
            return;
        }

        try {
            Mail::raw(__('qalam-chat::messages.notify_body', ['name' => (string) $conversation->name, 'contact' => (string) $conversation->contact, 'message' => $text, 'url' => url('/admin/qalam-chat/'.$conversation->id)]), fn ($m) => $m->to($to)->subject(__('qalam-chat::messages.notify_subject', ['name' => (string) $conversation->name])));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
