<?php

namespace QalamStore\Subscriptions;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** The billing periods a subscription product can have. */
final class Interval
{
    public const MONTHS = ['week' => 0, 'month' => 1, 'quarter' => 3, 'half_year' => 6, 'year' => 12];

    public static function valid(?string $interval): bool
    {
        return is_string($interval) && array_key_exists($interval, self::MONTHS);
    }

    /** The next billing date: a week later, or whole months later on the same day (the 31st becomes the month's last day). */
    public static function add(DateTimeInterface $from, string $interval): CarbonImmutable
    {
        $date = CarbonImmutable::instance($from);

        return $interval === 'week' ? $date->addWeek() : $date->addMonthsNoOverflow(self::MONTHS[$interval] ?? 1);
    }

    /** "every month" style labels for the admin select. */
    public static function options(): array
    {
        return collect(array_keys(self::MONTHS))->mapWithKeys(fn (string $i) => [$i => __('qalam-store::subscriptions.interval_'.$i)])->all();
    }

    /** The words after a price: "100 SAR per month". */
    public static function per(string $interval, ?string $locale = null): string
    {
        return __('qalam-store::subscriptions.per_'.$interval, [], $locale);
    }
}
