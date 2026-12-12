<?php

namespace QalamForms;

use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\Mail;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;
use QalamForms\Payments\Payments;
use Throwable;

/**
 * What happens once a message is in: the email alert, the "qalam-forms.submitted" hook and the webhook,
 * in the site language. A form that takes payment sends them when the payment is confirmed, never before.
 */
final class Alerts
{
    public static function send(Form $form, array $data, ?string $page, ?Submission $submission = null, ?string $locale = null): void
    {
        $plugin = app(PluginManager::class)->instance('qalam-forms');
        $visitor = app()->getLocale();
        app()->setLocale($locale ?? Locales::default());

        try {
            self::mail($form, $data, (string) ($form->notify_email ?: $plugin?->setting('notify_email')), $submission);
            Hooks::doAction('qalam-forms.submitted', $form, $data);
            Webhook::dispatch($form, $data, $page, $submission);
        } finally {
            app()->setLocale($visitor);
        }
    }

    public static function paid(Submission $submission): void
    {
        $form = $submission->form;

        if ($form) {
            self::send($form, (array) $submission->data, $submission->page_url, $submission);
        }
    }

    private static function mail(Form $form, array $data, string $to, ?Submission $submission): void
    {
        $recipients = array_values(array_filter(array_map('trim', explode(',', $to)), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));

        if ($recipients === []) {
            return;
        }

        $lines = [__('qalam-forms::messages.mail_intro', ['form' => $form->name]), ''];

        foreach ($data as $item) {
            $value = is_bool($item['value']) ? ($item['value'] ? '✓' : '✗') : (is_scalar($item['value']) ? (string) $item['value'] : '');
            $lines[] = $item['label'].': '.$value;
        }

        if ($submission?->payment_status !== null) {
            $lines[] = '';
            $lines[] = __('qalam-forms::messages.mail_payment', [
                'amount' => Payments::format((int) $submission->amount),
                'status' => $submission->paymentLabel(),
                'reference' => (string) $submission->payment_reference,
            ]);
        }

        $replyTo = collect($data)->first(fn ($item, $name) => ($form->field($name)['type'] ?? null) === 'email');

        try {
            Mail::raw(implode("\n", $lines), function ($message) use ($recipients, $form, $replyTo, $submission) {
                $message->to($recipients)->subject(__($submission?->payment_status === 'paid' ? 'qalam-forms::messages.mail_subject_paid' : 'qalam-forms::messages.mail_subject', ['form' => $form->name]));

                if ($replyTo && filter_var($replyTo['value'], FILTER_VALIDATE_EMAIL)) {
                    $message->replyTo($replyTo['value']);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
