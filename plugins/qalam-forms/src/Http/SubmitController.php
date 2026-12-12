<?php

namespace QalamForms\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use QalamForms\Alerts;
use QalamForms\Conditions;
use QalamForms\Formula;
use QalamForms\Locales;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;
use QalamForms\Payments\Payments;

class SubmitController
{
    public const UPLOADS_PER_VISITOR = 10;

    public const UPLOAD_MB_PER_FORM = 250;

    public function __invoke(Request $request, string $form): \Symfony\Component\HttpFoundation\Response
    {
        $siteLocale = FrontendController::bootLocale();
        // The form posts to one URL for every language, so it tells us the language it was shown in:
        // messages and translated option labels follow the visitor's language.
        $visitorLocale = $request->input('_locale');

        if (is_string($visitorLocale) && $visitorLocale !== '' && Locales::exists($visitorLocale)) {
            app()->setLocale($visitorLocale);
        }

        $plugin = app(PluginManager::class)->instance('qalam-forms');
        $record = Form::query()->where('slug', $form)->where('is_active', true)->first();

        if (! $record) {
            return $this->fail($request, __('qalam-forms::messages.not_found'), 404);
        }

        $key = 'qalam-forms:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, max(1, (int) $plugin->setting('per_minute', 5)))) {
            return $this->fail($request, __('qalam-forms::messages.too_many'), 429);
        }

        RateLimiter::hit($key, 60);

        if (! \App\Core\Security\AntiBot::passes($request, (int) $plugin->setting('min_seconds', 3))) {
            return $this->succeed($request, $record);
        }

        $captcha = Hooks::applyFilters('captcha.verify', null, $request, 'forms');

        if (is_string($captcha)) {
            return $this->fail($request, $captcha, 422);
        }

        $data = [];
        $errors = [];
        $files = [];
        $paying = $record->takesPayment();

        if (! $paying && ! empty($record->payment['enabled'])) {
            return $this->fail($request, __('qalam-forms::messages.payments_unavailable'), 503);
        }

        $default = Locales::default();
        $answers = [];

        foreach ((array) $record->fields as $field) {
            if (! is_array($field) || in_array($field['type'] ?? '', ['file', ...Form::INPUTLESS], true) || ($field['name'] ?? '') === '' || (! $paying && in_array($field['type'] ?? '', Form::PAYMENT_TYPES, true))) {
                continue;
            }

            $answer = $field['type'] === 'checkbox' ? $request->boolean($field['name']) : $request->input($field['name']);
            $answers[$field['name']] = is_string($answer) && in_array($field['type'], ['select', 'radio'], true) ? Form::optionValue($field, trim($answer)) : $answer;
        }

        $visible = Conditions::visible((array) $record->fields, $answers);
        $counted = self::countedNumbers($record, $paying);

        foreach ((array) $record->fields as $field) {
            if (! is_array($field)) {
                continue;
            }

            // Messages use the label in the visitor's language; the submission keeps the default-language
            // label, so the dashboard, CSV export and alerts read the same whatever language was used.
            $shown = Form::fieldIn($field);
            $stored = Form::fieldIn($field, $default);
            $field = $shown;
            $name = $field['name'];

            if (! isset($visible[$name]) || in_array($field['type'], Form::INPUTLESS, true)) {
                continue;
            }

            if (in_array($field['type'], Form::PAYMENT_TYPES, true)) {
                if (! $paying) {
                    continue;
                }

                $read = $field['type'] === 'items'
                    ? Payments::readItems($field, $request->input($name), $default)
                    : Payments::readAmount($field, $request->input($name), $request->input($name.'_other'));

                if (is_string($read)) {
                    [$min, $max] = Payments::range($field);
                    $errors[] = $read === 'out_of_range'
                        ? __('qalam-forms::messages.amount_range', ['field' => $field['label'], 'min' => Payments::format($min), 'max' => Payments::format($max)])
                        : __('qalam-forms::messages.invalid', ['field' => $field['label']]);

                    continue;
                }

                [$text, $amount] = is_array($read) ? $read : [$read === null ? '' : Payments::decimal($read), (int) $read];

                if ($amount <= 0) {
                    if (! empty($field['required'])) {
                        $errors[] = __('qalam-forms::messages.required', ['field' => $field['label']]);
                    }

                    continue;
                }

                $data[$name] = ['label' => (string) $stored['label'], 'value' => $text, 'amount' => $amount];

                continue;
            }

            if ($field['type'] === 'file') {
                $upload = $request->file($name);

                if (! $upload instanceof \Illuminate\Http\UploadedFile) {
                    if (! empty($field['required'])) {
                        $errors[] = __('qalam-forms::messages.required', ['field' => $field['label']]);
                    }

                    continue;
                }

                if (! self::acceptableFile($upload)) {
                    $errors[] = __('qalam-forms::messages.file_invalid', ['field' => $field['label'], 'size' => (int) (Form::FILE_MAX_KB / 1024)]);

                    continue;
                }

                $files[$name] = $upload;
                $data[$name] = ['label' => (string) $stored['label'], 'value' => self::fileName($upload)];

                continue;
            }

            $value = $request->input($name);
            $value = is_string($value) ? trim(mb_substr($value, 0, $field['type'] === 'textarea' ? 5000 : 500)) : $value;

            if ($field['type'] !== 'checkbox' && $value !== null && ! is_string($value)) {
                $errors[] = __('qalam-forms::messages.invalid', ['field' => $field['label']]);

                continue;
            }

            if ($field['type'] === 'checkbox') {
                $value = $request->boolean($name);
            }

            // Options are submitted (and stored) as their default-language value, in every language.
            if (in_array($field['type'], ['select', 'radio'], true) && is_string($value) && $value !== '') {
                $value = Form::optionValue($field, $value);
            }

            if (! empty($field['required']) && ($value === null || $value === '' || $value === false)) {
                $errors[] = __('qalam-forms::messages.required', ['field' => $field['label']]);

                continue;
            }

            if ($value !== null && $value !== '' && ! $this->valid($field, $value)) {
                $errors[] = __('qalam-forms::messages.invalid', ['field' => $field['label']]);

                continue;
            }

            if ($field['type'] === 'number' && isset($counted[$name]) && $value !== null && $value !== '' && ! preg_match('/^\d+$/', (string) $value)) {
                $errors[] = __('qalam-forms::messages.whole_number', ['field' => $field['label']]);

                continue;
            }

            $data[$name] = ['label' => (string) $stored['label'], 'value' => $value];
        }

        if ($errors !== []) {
            return $this->fail($request, implode(' ', $errors), 422);
        }

        $spam = $this->spam($request, $record, $data);

        if ($spam !== null) {
            return $this->fail($request, $spam, 422);
        }

        $numbers = [];
        $data = self::withCalculations((array) $record->fields, $answers, $visible, $data, $default, $numbers);
        $amount = null;

        if ($paying) {
            $amount = Payments::amount($record, $numbers);

            if ($amount === null || $amount < (int) Payments::provider()?->minimum()) {
                return $this->fail($request, $amount === null ? __('qalam-forms::messages.amount_invalid') : __('qalam-forms::messages.amount_too_small', ['amount' => Payments::format((int) Payments::provider()?->minimum())]), 422);
            }
        }

        if ($files !== [] && ! $this->roomForFiles($request, $record, $files)) {
            return $this->fail($request, __('qalam-forms::messages.uploads_full'), 429);
        }

        // An attached file is kept with its submission even when the form does not store messages, otherwise it would be lost.
        $page = mb_substr((string) $request->input('_page', $request->headers->get('referer')), 0, 500) ?: null;

        $submission = null;

        if ($record->store_submissions || $files !== [] || $paying) {
            foreach ($files as $name => $upload) {
                $extension = strtolower($upload->getClientOriginalExtension());
                $data[$name]['file'] = $upload->storeAs('qalam-forms/'.$record->id.'/'.now()->format('Y/m'), \Illuminate\Support\Str::random(40).'.'.$extension, 'local');
            }

            $submission = Submission::query()->create([
                'form_id' => $record->id,
                'data' => $data,
                'page_url' => $page,
                'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
            ] + ($paying ? [
                'payment_status' => 'pending',
                'amount' => $amount,
                'currency' => Payments::currency(),
                'token' => \Illuminate\Support\Str::random(40),
                'locale' => app()->getLocale(),
            ] : []));
        }

        if ($paying && $submission) {
            $pay = route('qalam-forms.pay', ['submission' => $submission->id, 't' => $submission->token]);

            return $request->expectsJson() ? response()->json(['ok' => true, 'message' => __('qalam-forms::messages.to_payment'), 'redirect' => $pay]) : redirect()->to($pay);
        }

        Alerts::send($record, $data, $page, null, $siteLocale);

        return $this->succeed($request, $record);
    }

    /**
     * Number fields a calculation uses, or the payment amount comes from: these take whole numbers
     * of 0 or more only, so nobody can lower a total with a fraction or a negative quantity.
     *
     * @return array<string, true>
     */
    public static function countedNumbers(Form $form, bool $paying): array
    {
        $names = [];

        foreach ((array) $form->fields as $field) {
            if (is_array($field) && ($field['type'] ?? '') === 'calculation') {
                foreach (Formula::references((string) ($field['formula'] ?? '')) as $ref) {
                    $names[$ref] = true;
                }
            }
        }

        $payment = (array) $form->payment;

        if ($paying && ($payment['source'] ?? 'fixed') === 'field' && filled($payment['field'] ?? null)) {
            $names[(string) $payment['field']] = true;
        }

        return $names;
    }

    /**
     * Works out each visible calculated field from the submitted answers, in form order, so one
     * calculation can use an earlier one. Hidden fields count as 0. The page's own number is ignored.
     */
    public static function withCalculations(array $fields, array $answers, array $visible, array $data, string $locale, ?array &$numbers = null): array
    {
        $numbers = [];

        foreach ($fields as $field) {
            if (! is_array($field) || ($field['name'] ?? '') === '') {
                continue;
            }

            $name = (string) $field['name'];

            if (in_array($field['type'] ?? '', Form::PAYMENT_TYPES, true)) {
                $numbers[$name] = isset($visible[$name]) ? Payments::number((array) ($data[$name] ?? [])) : 0.0;

                continue;
            }

            if (($field['type'] ?? '') !== 'calculation') {
                $numbers[$name] = isset($visible[$name]) ? Formula::number($answers[$name] ?? null) : 0.0;

                continue;
            }

            $result = isset($visible[$name]) ? Formula::evaluate((string) ($field['formula'] ?? ''), $numbers) : null;
            $numbers[$name] = $result ?? 0.0;

            if (isset($visible[$name])) {
                $data[$name] = ['label' => (string) Form::fieldIn($field, $locale)['label'], 'value' => Formula::format($result, (int) ($field['decimals'] ?? 2))];
            }
        }

        return $data;
    }

    /** Files people may send without an account, per day: UPLOADS_PER_VISITOR per visitor and UPLOAD_MB_PER_FORM per form, so nobody can fill the disk. */
    private function roomForFiles(Request $request, Form $form, array $files): bool
    {
        $day = now()->format('Ymd');
        $visitor = 'qalam-forms-files:'.$day.':'.sha1((string) $request->ip());
        $bytes = 'qalam-forms-bytes:'.$day.':'.$form->id;
        $size = array_sum(array_map(fn ($file) => (int) $file->getSize(), $files));

        Cache::add($visitor, 0, 86400);
        Cache::add($bytes, 0, 86400);
        $count = (int) Cache::increment($visitor, count($files));
        $total = (int) Cache::increment($bytes, $size);

        if ($count > self::UPLOADS_PER_VISITOR || $total > self::UPLOAD_MB_PER_FORM * 1024 * 1024) {
            Cache::decrement($visitor, count($files));
            Cache::decrement($bytes, $size);

            return false;
        }

        return true;
    }

    /** An attached file, for staff who may read form messages. */
    public function download(int $submission, string $field): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(auth()->user()?->can('customers.manage'), 403);

        $item = Submission::query()->findOrFail($submission)->data[$field] ?? null;
        $path = is_array($item) ? ($item['file'] ?? null) : null;

        abort_unless(is_string($path) && str_starts_with($path, 'qalam-forms/') && ! str_contains($path, '..') && \Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($path, (string) ($item['value'] ?? basename($path)), ['X-Content-Type-Options' => 'nosniff']);
    }

    public static function acceptableFile(\Illuminate\Http\UploadedFile $file): bool
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! $file->isValid() || ! isset(Form::FILE_TYPES[$extension]) || $file->getSize() > Form::FILE_MAX_KB * 1024 || $file->getSize() === 0) {
            return false;
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        return in_array($mime, Form::FILE_TYPES[$extension], true);
    }

    /** The visitor's file name, as plain text, for the dashboard, alerts and the download. */
    public static function fileName(\Illuminate\Http\UploadedFile $file): string
    {
        $name = preg_replace('/[^\pL\pN ._()\-]+/u', '_', basename($file->getClientOriginalName())) ?? 'file';

        return mb_substr(trim($name, ' ._') ?: 'file', 0, 150);
    }

    private function valid(array $field, mixed $value): bool
    {
        $options = Form::options($field['options'] ?? null);

        return match ($field['type']) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'number' => is_numeric($value),
            'tel' => (bool) preg_match('/^[0-9+\-\s()]{5,25}$/', (string) $value),
            'date' => strtotime((string) $value) !== false,
            'select', 'radio' => in_array($value, $options, true),
            default => true,
        };
    }

    private function succeed(Request $request, Form $form): JsonResponse|RedirectResponse
    {
        $redirect = self::safeTarget((string) $form->redirect_url);
        $message = $form->successMessage();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'redirect' => $redirect]);
        }

        if ($redirect) {
            return redirect()->to($redirect);
        }

        $back = self::safeTarget((string) ($request->input('_page') ?: $request->headers->get('referer'))) ?? url('/');
        $separator = str_contains($back, '?') ? '&' : '?';

        return redirect()->to(preg_replace('/#.*$/', '', $back).$separator.'form-sent='.rawurlencode($form->slug).'#qalam-form-'.$form->slug);
    }

    /**
     * A redirect target on this site, or null. url('/') has no trailing slash, so a plain prefix check
     * would also accept https://site.tld.evil.example; relative paths may not start with // or /\
     * (browsers treat both as another host).
     */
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

    /** Runs the shared spam filter (qalam-captcha) once per submission; returns the refusal message, or null to go on. */
    private function spam(Request $request, Form $form, array $data): ?string
    {
        $text = [];
        $name = '';
        $email = '';

        foreach ((array) $form->fields as $field) {
            $value = is_array($field) ? ($data[$field['name'] ?? '']['value'] ?? null) : null;

            if (! is_string($value) || $value === '' || in_array($field['type'] ?? '', ['select', 'radio'], true)) {
                continue;
            }

            if (($field['type'] ?? '') === 'email') {
                $email = $email === '' ? $value : $email;

                continue;
            }

            if ($name === '' && in_array(strtolower((string) $field['name']), ['name', 'full_name', 'fullname'], true)) {
                $name = $value;

                continue;
            }

            $text[] = $value;
        }

        $verdict = Hooks::applyFilters('spam.check', null, [
            'context' => 'forms',
            'scope' => (string) $form->slug,
            'text' => $text,
            'name' => $name,
            'email' => $email,
            'ip' => (string) $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'hold' => false,
        ]);

        return is_array($verdict) && ! empty($verdict['spam']) ? (string) ($verdict['message'] ?? __('qalam-forms::messages.invalid', ['field' => ''])) : null;
    }

    private function fail(Request $request, string $message, int $status): \Symfony\Component\HttpFoundation\Response
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], $status);
        }

        $back = self::safeTarget((string) $request->input('_page')) ?? url('/');

        return response('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><body style="font-family:system-ui;max-width:560px;margin:3rem auto;padding:0 1rem" dir="'.qalam_dir().'"><p>'.e($message).'</p><p><a href="'.e($back).'">'.e(__('qalam-forms::messages.back')).'</a></p>', $status);
    }
}
