<?php

namespace QalamComments\Http;

use App\Core\Settings\AdminEmail;
use App\Http\Controllers\FrontendController;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Themes\ViewData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use QalamComments\Models\Comment;
use QalamComments\Moderator;
use QalamComments\Plugin;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CommentController
{
    public function __invoke(Request $request, int $post): Response
    {
        FrontendController::bootLocale();

        /** @var Plugin $plugin */
        $plugin = app(PluginManager::class)->instance('qalam-comments');
        $record = Post::query()->published()->find($post);
        $t = fn (string $key, array $replace = []) => __('qalam-comments::messages.'.$key, $replace);

        if (! $record || ! $plugin->enabledFor($record->type)) {
            return $this->reply($request, false, $t('not_found'), 404);
        }

        app()->setLocale($record->locale);

        if (! $plugin->isOpen($record)) {
            return $this->reply($request, false, $t('closed'), 403, $record);
        }

        $key = 'qalam-comments:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, max(1, (int) $plugin->setting('per_minute', 3)))) {
            return $this->reply($request, false, $t('too_many'), 429, $record);
        }

        RateLimiter::hit($key, 60);

        if (! \App\Core\Security\AntiBot::passes($request, (int) $plugin->setting('min_seconds', 4))) {
            return $this->reply($request, true, $t('pending'), 200, $record);
        }

        $captcha = Hooks::applyFilters('captcha.verify', null, $request, 'comments');

        if (is_string($captcha)) {
            return $this->reply($request, false, $captcha, 422, $record);
        }

        $user = $request->user();

        if ($user !== null && ! hash_equals((string) $request->session()->token(), (string) $request->input('_token'))) {
            return $this->reply($request, false, $t('expired'), 419, $record);
        }

        if ($user === null && $plugin->membersOnly()) {
            return $this->reply($request, false, $t('members_only'), 403, $record);
        }

        $name = $user ? mb_substr(trim((string) $user->name), 0, 80) : trim(strip_tags((string) $request->input('name')));
        $email = $user ? mb_strtolower((string) $user->email) : (mb_strtolower(trim((string) $request->input('email'))) ?: null);
        $body = trim(str_replace("\r\n", "\n", (string) $request->input('body')));
        $errors = [];

        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $errors[] = $t('invalid_name');
        }

        if (($email === null && $plugin->setting('require_email', true)) || ($email !== null && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 160))) {
            $errors[] = $t('invalid_email');
        }

        if (mb_strlen($body) < 2 || mb_strlen($body) > 5000) {
            $errors[] = $t('invalid_body');
        }

        $parent = null;

        if ($request->filled('parent_id')) {
            $parent = $plugin->depth() > 1 ? Comment::query()->approved()->where('post_id', $record->id)->find((int) $request->input('parent_id')) : null;
            $chain = [];

            for ($node = $parent; $node !== null && count($chain) <= Plugin::MAX_DEPTH * 4; $node = $node->parent) {
                array_unshift($chain, $node);
            }

            $parent = $chain === [] ? null : $chain[min(count($chain), $plugin->depth() - 1) - 1];

            if (! $parent) {
                $errors[] = $t('invalid_parent');
            }
        }

        if ($errors !== []) {
            return $this->reply($request, false, implode(' ', $errors), 422, $record);
        }

        $spam = Hooks::applyFilters('spam.check', null, [
            'context' => 'comments',
            'text' => ['body' => $body],
            'name' => $name,
            'email' => $email,
            'ip' => (string) $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'hold' => true,
        ]);
        $flagged = is_array($spam) && ($spam['spam'] ?? false) === true;

        if ($flagged && ($spam['action'] ?? null) !== 'hold') {
            return $this->reply($request, false, is_string($spam['message'] ?? null) ? $spam['message'] : $t('rejected'), 422, $record);
        }

        $reasons = $flagged ? array_values(array_filter((array) ($spam['reasons'] ?? []), 'is_string')) : [];

        $comment = Comment::query()->create([
            'post_id' => $record->id,
            'parent_id' => $parent?->id,
            'user_id' => $user?->id,
            'name' => $name,
            'email' => $email,
            'body' => $body,
            'status' => $flagged ? Comment::SPAM : (new Moderator($plugin))->status($name, $email, $body, $user?->id),
            'spam_reasons' => $reasons !== [] ? mb_substr(implode(',', $reasons), 0, 255) : null,
            'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
        ]);

        if ($comment->status !== Comment::SPAM) {
            $this->notify($plugin, $record, $comment);
        }

        return $comment->status === Comment::APPROVED
            ? $this->reply($request, true, $t('published'), 200, $record, $comment)
            : $this->reply($request, true, $t('pending'), 200, $record);
    }

    private function notify(Plugin $plugin, Post $post, Comment $comment): void
    {
        $recipients = $plugin->setting('notify', true) ? AdminEmail::recipients((string) $plugin->setting('notify_email')) : [];

        if ($recipients === []) {
            return;
        }

        $lines = [
            __('qalam-comments::messages.mail_intro', ['post' => $post->title]),
            '',
            $comment->name.($comment->email ? ' <'.$comment->email.'>' : ''),
            '',
            $comment->body,
            '',
            __('qalam-comments::messages.mail_status', ['status' => Comment::statuses()[$comment->status]]),
            url('/admin/qalam-comments'),
        ];

        try {
            Mail::raw(implode("\n", $lines), function ($message) use ($recipients, $post, $comment) {
                $message->to($recipients)->subject(__('qalam-comments::messages.mail_subject', ['post' => $post->title]));

                if ($comment->email) {
                    $message->replyTo($comment->email, $comment->name);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Sends a visitor to the sign-in page and brings them back to the comments afterwards. */
    public function signIn(int $post): Response
    {
        $record = Post::query()->published()->findOrFail($post);
        session()->put('url.intended', ViewData::postUrl($record).'#comments');

        return redirect()->to(filament()->getLoginUrl());
    }

    private function reply(Request $request, bool $ok, string $message, int $status, ?Post $post = null, ?Comment $comment = null): Response
    {
        $back = $post ? ViewData::postUrl($post) : url('/');

        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $message, 'comment' => $comment?->toView()], $status);
        }

        if ($ok) {
            return redirect()->to($back.($comment ? '#comment-'.$comment->id : '#comments'));
        }

        return response('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><body style="font-family:system-ui;max-width:560px;margin:3rem auto;padding:0 1rem" dir="'.qalam_dir().'"><p>'.e($message).'</p><p><a href="'.e($back).'#comments">'.e(__('qalam-comments::messages.back')).'</a></p>', $status);
    }
}
