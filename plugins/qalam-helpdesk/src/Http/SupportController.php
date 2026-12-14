<?php

namespace QalamHelpdesk\Http;

use App\Core\Security\AntiBot;
use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use QalamHelpdesk\Desk;
use QalamHelpdesk\Models\Message;
use QalamHelpdesk\Models\Ticket;
use Symfony\Component\HttpFoundation\Response;

class SupportController
{
    public function index(): Response
    {
        $locale = FrontendController::bootLocale();
        $title = (string) Desk::plugin()?->setting('title_'.$locale) ?: __('qalam-helpdesk::messages.page_title');

        return app(ThemeRenderer::class)->render(['@qalam-helpdesk/page'], [
            'support' => [
                'title' => $title,
                'html' => view('qalam-helpdesk::new', [
                    'intro' => (string) Desk::plugin()?->setting('intro_'.$locale),
                    'categories' => Desk::categories(),
                    'attachments' => Desk::attachmentsAllowed(),
                    'action' => route('qalam-helpdesk.store'),
                    'lookup' => route('qalam-helpdesk.lookup'),
                    'token' => AntiBot::token(),
                    'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'forms'),
                    'locale' => $locale,
                    'sent' => request()->query('links') === '1',
                ])->render(),
            ],
            'seo' => ['title' => $title, 'canonical' => Locales::url('/support', $locale)],
        ]);
    }

    public function show(Request $request, string $reference): Response
    {
        $locale = FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $ticket = $this->ticket($reference, $request->query('k'));

        $response = app(ThemeRenderer::class)->render(['@qalam-helpdesk/page'], [
            'support' => [
                'title' => $ticket->subject,
                'html' => view('qalam-helpdesk::ticket', [
                    'ticket' => $ticket,
                    'messages' => $ticket->messages()->where('internal', false)->with('user:id,name')->get(),
                    'key' => (string) $ticket->access_key,
                    'attachments' => Desk::attachmentsAllowed(),
                    'reply' => route('qalam-helpdesk.reply', $ticket->reference),
                    'close' => route('qalam-helpdesk.close', $ticket->reference),
                    'notice' => match ((string) $request->query('done')) {
                        'opened' => __('qalam-helpdesk::messages.opened'),
                        'replied' => __('qalam-helpdesk::messages.replied'),
                        'closed' => __('qalam-helpdesk::messages.closed_done'),
                        default => null,
                    },
                    'locale' => $locale,
                ])->render(),
            ],
            'seo' => ['title' => $ticket->reference.' · '.$ticket->subject, 'noindex' => true],
        ]);

        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    public function store(Request $request): Response
    {
        FrontendController::bootLocale();
        $this->visitorLocale($request);
        $key = 'qalam-helpdesk:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->fail($request, __('qalam-helpdesk::messages.too_many'), 429);
        }

        RateLimiter::hit($key, 3600);

        if (! AntiBot::passes($request, (int) Desk::plugin()?->setting('min_seconds', 4))) {
            return $request->expectsJson() ? response()->json(['ok' => true, 'message' => __('qalam-helpdesk::messages.opened')]) : redirect()->to(Locales::url('/support'));
        }

        $captcha = Hooks::applyFilters('captcha.verify', null, $request, 'forms');

        if (is_string($captcha)) {
            return $this->fail($request, $captcha, 422);
        }

        $data = [
            'name' => self::line($request->input('name'), 150),
            'email' => self::line($request->input('email'), 190),
            'subject' => self::line($request->input('subject'), 200),
            'category' => self::line($request->input('category'), 80),
            'body' => trim(mb_substr((string) $request->input('body'), 0, Desk::BODY_MAX)),
            'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
        ];
        $errors = [];

        foreach (['name', 'subject', 'body'] as $field) {
            if ($data[$field] === '') {
                $errors[] = __('qalam-helpdesk::messages.need_'.$field);
            }
        }

        if (! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = __('qalam-helpdesk::messages.need_email');
        }

        $categories = Desk::categories();
        $data['category'] = in_array($data['category'], $categories, true) ? $data['category'] : null;
        $file = $this->upload($request, $errors);

        if ($errors !== []) {
            return $this->fail($request, implode(' ', $errors), 422);
        }

        $verdict = Hooks::applyFilters('spam.check', null, [
            'context' => 'forms', 'scope' => 'qalam-helpdesk', 'text' => [$data['subject'], $data['body']],
            'name' => $data['name'], 'email' => $data['email'], 'ip' => (string) $request->ip(), 'user_agent' => (string) $request->userAgent(), 'hold' => false,
        ]);

        if (is_array($verdict) && ! empty($verdict['spam'])) {
            return $this->fail($request, (string) ($verdict['message'] ?? __('qalam-helpdesk::messages.failed')), 422);
        }

        $ticket = Desk::open($data, $file);
        $target = $ticket->link().'&done=opened';

        return $request->expectsJson() ? response()->json(['ok' => true, 'message' => __('qalam-helpdesk::messages.opened'), 'redirect' => $target]) : redirect()->to($target);
    }

    public function reply(Request $request, string $reference): Response
    {
        FrontendController::bootLocale();
        $this->visitorLocale($request);
        $ticket = $this->ticket($reference, $request->input('k'));
        $body = trim(mb_substr((string) $request->input('body'), 0, Desk::BODY_MAX));
        $errors = [];

        if ($body === '') {
            $errors[] = __('qalam-helpdesk::messages.need_body');
        }

        $file = $this->upload($request, $errors);

        if ($errors !== []) {
            return $this->fail($request, implode(' ', $errors), 422);
        }

        Desk::customerReply($ticket, $body, $file);

        return redirect()->to($ticket->link().'&done=replied#reply');
    }

    public function close(Request $request, string $reference): Response
    {
        FrontendController::bootLocale();
        $ticket = $this->ticket($reference, $request->input('k'));
        $ticket->forceFill(['status' => 'closed'])->save();

        return redirect()->to($ticket->link().'&done=closed');
    }

    public function lookup(Request $request): Response
    {
        FrontendController::bootLocale();
        $this->visitorLocale($request);

        if (! AntiBot::passes($request, 2)) {
            return redirect()->to(Locales::url('/support').'?links=1#lookup');
        }

        $captcha = Hooks::applyFilters('captcha.verify', null, $request, 'forms');

        if (is_string($captcha)) {
            return $this->fail($request, $captcha, 422);
        }

        $email = self::line($request->input('email'), 190);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) && RateLimiter::attempt('qalam-helpdesk-links:'.sha1(mb_strtolower($email)), 2, fn () => true, 3600)) {
            Desk::sendLinks($email);
        }

        return redirect()->to(Locales::url('/support').'?links=1#lookup');
    }

    public function file(Request $request, int $message): Response
    {
        $record = Message::query()->with('ticket')->findOrFail($message);
        $staff = (bool) auth()->user()?->can('customers.manage');
        abort_unless($staff || (! $record->internal && $record->ticket?->opensWith($request->query('k'))), 404);
        abort_unless($record->file_path && str_starts_with($record->file_path, 'qalam-helpdesk/') && ! str_contains($record->file_path, '..') && Storage::disk(Message::DISK)->exists($record->file_path), 404);

        return Storage::disk(Message::DISK)->download($record->file_path, (string) ($record->file_name ?: basename($record->file_path)), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    private function ticket(string $reference, mixed $key): Ticket
    {
        $ticket = Ticket::query()->where('reference', $reference)->first();
        abort_unless($ticket && $ticket->opensWith($key), 404);

        return $ticket;
    }

    private function upload(Request $request, array &$errors): ?UploadedFile
    {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile || ! Desk::attachmentsAllowed()) {
            return null;
        }

        if (! Desk::acceptableFile($file)) {
            $errors[] = __('qalam-helpdesk::messages.bad_file', ['size' => (int) (Desk::FILE_MAX_KB / 1024)]);

            return null;
        }

        if (! Desk::roomForFile()) {
            $errors[] = __('qalam-helpdesk::messages.too_many');

            return null;
        }

        return $file;
    }

    private function visitorLocale(Request $request): void
    {
        $locale = $request->input('_locale');

        if (is_string($locale) && $locale !== '' && Locales::isEnabled($locale)) {
            app()->setLocale($locale);
        }
    }

    private static function line(mixed $value, int $max): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_substr(is_string($value) ? $value : '', 0, $max)));
    }

    private function fail(Request $request, string $message, int $status): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], $status);
        }

        return response('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="referrer" content="no-referrer"><body style="font-family:system-ui;max-width:560px;margin:3rem auto;padding:0 1rem" dir="'.qalam_dir().'"><p>'.e($message).'</p><p><a href="'.e(Locales::url('/support')).'">'.e(__('qalam-helpdesk::messages.back')).'</a></p>', $status);
    }
}
