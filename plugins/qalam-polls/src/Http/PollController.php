<?php

namespace QalamPolls\Http;

use App\Core\Security\AntiBot;
use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use QalamPolls\Models\Poll;
use QalamPolls\Models\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PollController
{
    public const COOKIE_DAYS = 365;

    public function answer(Request $request, string $poll): HttpResponse
    {
        FrontendController::bootLocale();
        $this->visitorLocale($request);
        $request->attributes->set('qalam.no_cache', true);
        $record = Poll::query()->where('slug', $poll)->first();

        if (! $record || ! $record->is_active) {
            return $this->reply($request, false, __('qalam-polls::messages.not_found'), 404);
        }

        if (! $record->isOpen()) {
            return $this->reply($request, false, __('qalam-polls::messages.closed'), 410);
        }

        $plugin = app(PluginManager::class)->instance('qalam-polls');
        $key = 'qalam-polls:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, max(1, (int) $plugin->setting('per_minute', 10)))) {
            return $this->reply($request, false, __('qalam-polls::messages.too_many'), 429);
        }

        RateLimiter::hit($key, 60);

        if (! AntiBot::passes($request, (int) $plugin->setting('min_seconds', 2))) {
            return $this->reply($request, true, $this->thanks($record));
        }

        $voter = self::voter($record, (string) $request->ip());

        if ($this->answered($request, $record, $voter)) {
            return $this->reply($request, false, __('qalam-polls::messages.already'), 409, $record->showsResults(true) ? ['results' => $record->publicTally()] : []);
        }

        [$answers, $errors] = $record->read((array) $request->input('a', []));

        if ($errors !== []) {
            return $this->reply($request, false, implode(' ', $errors), 422);
        }

        $marked = $record->kind === 'quiz' ? $record->mark($answers) : null;

        $response = DB::transaction(function () use ($record, $answers, $marked, $voter) {
            $response = Response::query()->create(['poll_id' => $record->id, 'answers' => $answers, 'score' => $marked['score'] ?? null, 'voter' => $voter, 'created_at' => now()]);
            Poll::query()->whereKey($record->id)->increment('responses_count');

            return $response;
        });

        $record->forgetTally();
        Hooks::doAction('qalam-polls.answered', $record, $response);

        $extra = [];

        if ($marked !== null) {
            $extra['quiz'] = $marked;
        }

        if ($record->showsResults(true)) {
            $extra['results'] = $record->publicTally();
        }

        $reply = $this->reply($request, true, $this->thanks($record), 200, $extra);

        if ($record->limit === 'browser') {
            $reply->withCookie(cookie(self::cookie($record), '1', self::COOKIE_DAYS * 1440));
        }

        return $reply;
    }

    public function results(Request $request, string $poll): JsonResponse
    {
        FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $record = Poll::query()->where('slug', $poll)->where('is_active', true)->first();
        abort_unless($record, 404);

        $answered = $this->answered($request, $record, self::voter($record, (string) $request->ip()));

        if (! $record->showsResults($answered)) {
            return response()->json(['ok' => false, 'answered' => $answered, 'message' => __('qalam-polls::messages.results_hidden')], 403, ['Cache-Control' => 'private, no-store']);
        }

        return response()->json(['ok' => true, 'answered' => $answered, 'results' => $record->publicTally()], 200, ['Cache-Control' => 'private, no-store']);
    }

    public static function voter(Poll $poll, string $ip): string
    {
        return hash_hmac('sha256', $poll->id.'|'.$ip, (string) config('app.key'));
    }

    public static function cookie(Poll $poll): string
    {
        return 'qalam_poll_'.$poll->id;
    }

    private function answered(Request $request, Poll $poll, string $voter): bool
    {
        return match ($poll->limit) {
            'browser' => $request->cookies->get(self::cookie($poll)) === '1',
            'network' => Response::query()->where('poll_id', $poll->id)->where('voter', $voter)->exists(),
            default => false,
        };
    }

    private function thanks(Poll $poll): string
    {
        return trim((string) $poll->thanks) ?: (string) __('qalam-polls::messages.thanks_'.$poll->kind);
    }

    private function visitorLocale(Request $request): void
    {
        $locale = $request->input('_locale');

        if (is_string($locale) && $locale !== '' && Locales::isEnabled($locale)) {
            app()->setLocale($locale);
        }
    }

    private function reply(Request $request, bool $ok, string $message, int $status = 200, array $extra = []): HttpResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $message] + $extra, $status, ['Cache-Control' => 'private, no-store']);
        }

        $back = self::safeTarget((string) ($request->input('_page') ?: $request->headers->get('referer'))) ?? url('/');

        if ($ok) {
            return redirect()->to(preg_replace('/#.*$/', '', $back).(str_contains($back, '?') ? '&' : '?').'poll-sent=1');
        }

        return response('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><body style="font-family:system-ui;max-width:560px;margin:3rem auto;padding:0 1rem" dir="'.qalam_dir().'"><p>'.e($message).'</p><p><a href="'.e($back).'">'.e(__('qalam-polls::messages.back')).'</a></p>', $status);
    }

    public static function safeTarget(string $target): ?string
    {
        $target = trim($target);
        $root = url('/');

        if ($target === '' || preg_match('/[\x00-\x1F\\\\]/', $target)) {
            return null;
        }

        if ($target === $root || str_starts_with($target, $root.'/') || str_starts_with($target, $root.'?') || str_starts_with($target, $root.'#')) {
            return $target;
        }

        return str_starts_with($target, '/') && ! str_starts_with($target, '//') ? $target : null;
    }
}
