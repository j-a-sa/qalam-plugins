<?php

namespace QalamBookings;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use QalamBookings\Models\Booking;
use Throwable;

final class Notifier
{
    public const CUSTOMER_EMAILS_PER_HOUR = 3;

    public static function received(Booking $booking): void
    {
        \App\Plugins\Hooks::doAction('qalam-bookings.created', $booking);

        if ($booking->status === 'confirmed') {
            \App\Plugins\Hooks::doAction('qalam-bookings.status', $booking, 'confirmed');
        }

        // The address is typed by the visitor and not verified: a few emails an hour per address, so the site
        // cannot be used to send its booking emails to someone else's inbox again and again.
        $cap = 'qalam-bookings-mail:'.sha1(mb_strtolower((string) $booking->email));

        if ($booking->email && ! RateLimiter::tooManyAttempts($cap, self::CUSTOMER_EMAILS_PER_HOUR)) {
            RateLimiter::hit($cap, 3600);
            self::customer($booking, $booking->status === 'confirmed' ? 'confirmed' : 'received');
        }

        $custom = trim((string) Config::get()['notify_email']);
        $to = filter_var($custom, FILTER_VALIDATE_EMAIL)
            ? [$custom]
            : User::role('admin')->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();

        if ($to !== []) {
            self::send($to, __('qalam-bookings::messages.mail_admin_subject', ['title' => $booking->title, 'when' => $booking->whenText()]), implode("\n", [
                __('qalam-bookings::messages.mail_admin_intro'),
                '',
                $booking->title.' — '.$booking->whenText(),
                $booking->name.' · '.$booking->phone.($booking->email ? ' · '.$booking->email : ''),
                $booking->seats > 1 ? __('qalam-bookings::messages.seats').': '.$booking->seats : '',
                (string) $booking->notes,
                '',
                url('/admin/qalam-bookings'),
            ]));
        }
    }

    public static function customer(Booking $booking, string $kind): void
    {
        if (! $booking->email) {
            return;
        }

        $locale = $booking->locale;
        self::send([$booking->email], __('qalam-bookings::messages.mail_'.$kind.'_subject', ['title' => $booking->title], $locale), implode("\n", [
            __('qalam-bookings::messages.mail_'.$kind, ['name' => self::plainName((string) $booking->name), 'title' => $booking->title, 'when' => $booking->whenText($locale)], $locale),
            '',
            __('qalam-bookings::messages.mail_manage', [], $locale).' '.$booking->url(),
        ]));
    }

    public static function reminders(): int
    {
        $hours = max(1, (int) Config::get()['reminder_hours']);
        $count = 0;

        Booking::query()
            ->where('status', 'confirmed')
            ->whereNull('reminded_at')
            ->whereBetween('starts_at', [now(), now()->addHours($hours)])
            ->orderBy('starts_at')->limit(200)->get()
            ->each(function (Booking $booking) use (&$count) {
                if (Booking::query()->whereKey($booking->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 0) {
                    return;
                }

                $booking->reminded_at = now();
                $booking->syncOriginalAttribute('reminded_at');
                self::customer($booking, 'reminder');
                \App\Plugins\Hooks::doAction('qalam-bookings.reminder', $booking);
                $count++;
            });

        return $count;
    }

    /** The visitor's name as it goes into an email from the site: no links or web addresses, short. */
    public static function plainName(string $name): string
    {
        $name = preg_replace('~(https?://|www\.)\S*|\S+\.[a-z]{2,}(/\S*)?~iu', '', strip_tags($name)) ?? '';

        return mb_substr(trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $name) ?? ''), 0, 40);
    }

    private static function send(array $to, string $subject, string $body): void
    {
        try {
            Mail::raw(trim($body), fn ($m) => $m->to($to)->subject($subject));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
