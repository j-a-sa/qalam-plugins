<?php

namespace QalamJobs;

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\Mail;
use QalamJobs\Models\Application;
use Throwable;

final class Mailer
{
    public static function received(Application $application): void
    {
        $plugin = app(PluginManager::class)->instance('qalam-jobs');
        $job = $application->job;
        $visitor = app()->getLocale();

        try {
            $staff = self::staff((string) $plugin?->setting('notify_email'));

            if ($staff !== []) {
                app()->setLocale(\App\Support\Locales::default());
                $lines = [
                    __('qalam-jobs::messages.mail_staff_intro', ['job' => $job?->title]),
                    '',
                    __('qalam-jobs::messages.name').': '.$application->name,
                    __('qalam-jobs::messages.email').': '.$application->email,
                    __('qalam-jobs::messages.phone').': '.($application->phone ?: '—'),
                    __('qalam-jobs::messages.link').': '.($application->link ?: '—'),
                    '',
                    (string) $application->cover,
                    '',
                    url('/admin/qalam-job-applications/'.$application->id),
                ];
                self::send($staff, __('qalam-jobs::messages.mail_staff_subject', ['job' => $job?->title, 'name' => $application->name]), implode("\n", $lines), $application->email);
            }

            if ($plugin?->setting('confirm_applicant', true)) {
                app()->setLocale($application->locale ?: $visitor);
                self::send([$application->email], __('qalam-jobs::messages.mail_applicant_subject', ['job' => $job?->title]), __('qalam-jobs::messages.mail_applicant_body', ['name' => $application->name, 'job' => $job?->title]));
            }
        } finally {
            app()->setLocale($visitor);
        }
    }

    /** @return list<string> */
    public static function staff(string $setting): array
    {
        $emails = array_values(array_filter(array_map('trim', explode(',', $setting)), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));

        if ($emails !== []) {
            return $emails;
        }

        try {
            return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'admin'))->pluck('email')->filter()->values()->all();
        } catch (Throwable) {
            return [];
        }
    }

    private static function send(array $to, string $subject, string $body, ?string $replyTo = null): void
    {
        try {
            Mail::raw($body, function ($message) use ($to, $subject, $replyTo) {
                $message->to($to)->subject($subject);

                if ($replyTo) {
                    $message->replyTo($replyTo);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
