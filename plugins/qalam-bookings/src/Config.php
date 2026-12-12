<?php

namespace QalamBookings;

use App\Core\Settings\Settings;

final class Config
{
    public const KEY = 'plugin.qalam-bookings';

    public const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    public static function defaults(): array
    {
        return [
            'base' => 'book',
            'title_ar' => 'احجز موعدك',
            'title_en' => 'Book an appointment',
            'auto_confirm' => false,
            'lead_hours' => 2,
            'max_days' => 30,
            'require_email' => false,
            'reminder_hours' => 24,
            // Unconfirmed (pending) bookings are cancelled after this many hours; 0 = never.
            'pending_expiry_hours' => 48,
            'notify_email' => '',
            'hours' => collect(self::DAYS)->mapWithKeys(fn ($d) => [$d => ['open' => ! in_array($d, ['fri', 'sat'], true), 'from' => '09:00', 'to' => '17:00']])->all(),
            'closed_dates' => [],
        ];
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), $values));
    }

    public static function timezone(): string
    {
        $tz = (string) qalam_setting('datetime.timezone', 'Asia/Riyadh');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Riyadh';
    }

    public static function base(): string
    {
        $base = trim((string) self::get()['base'], '/');

        return preg_match('/^[a-z0-9\-]{2,40}$/', $base) ? $base : 'book';
    }
}
