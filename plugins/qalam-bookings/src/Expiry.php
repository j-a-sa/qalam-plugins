<?php

namespace QalamBookings;

use Illuminate\Support\Facades\Cache;
use QalamBookings\Models\Booking;
use Throwable;

/**
 * Cancels bookings that stayed "pending" (unconfirmed) longer than the configured number of
 * hours, so abandoned or scripted requests stop holding slots and event seats.
 */
final class Expiry
{
    public static function hours(): int
    {
        return max(0, (int) (Config::get()['pending_expiry_hours'] ?? 48));
    }

    public static function run(int $limit = 500, bool $notifyLater = false): int
    {
        $hours = self::hours();

        if ($hours === 0) {
            return 0;
        }

        $cancelled = Booking::query()
            ->where('status', 'pending')
            ->where('created_at', '<', now()->subHours($hours))
            ->orderBy('id')->limit($limit)->get()
            ->filter(function (Booking $booking) {
                if (Booking::query()->whereKey($booking->id)->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]) === 0) {
                    return false;
                }

                $booking->status = 'cancelled';
                $booking->syncOriginalAttribute('status');

                return true;
            })->values();

        $notify = function () use ($cancelled) {
            foreach ($cancelled as $booking) {
                try {
                    \App\Plugins\Hooks::doAction('qalam-bookings.status', $booking, 'cancelled');
                    Notifier::customer($booking, 'cancelled');
                } catch (Throwable $e) {
                    report($e);
                }
            }
        };

        $notifyLater ? \Illuminate\Support\defer($notify) : $notify();

        return $cancelled->count();
    }

    /** Runs at most every 15 minutes from page requests, for sites whose cron job is missing; the emails go after the response. */
    public static function lazy(): void
    {
        try {
            if (self::hours() > 0 && Cache::add('qalam-bookings:expire-pending', 1, now()->addMinutes(15))) {
                self::run(100, notifyLater: true);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
