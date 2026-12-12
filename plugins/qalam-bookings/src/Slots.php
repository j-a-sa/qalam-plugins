<?php

namespace QalamBookings;

use Carbon\CarbonImmutable;
use QalamBookings\Models\Booking;
use QalamBookings\Models\Service;

final class Slots
{
    public static function forDate(Service $service, string $date): array
    {
        $config = Config::get();
        $tz = Config::timezone();

        try {
            $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $tz)->startOfDay();
        } catch (\Throwable) {
            return [];
        }

        if (! $day || $day->format('Y-m-d') !== $date || ! self::bookableDay($day, $config)) {
            return [];
        }

        $hours = $config['hours'][Config::DAYS[$day->dayOfWeek]] ?? null;

        if (! $hours || empty($hours['open']) || ! preg_match('/^\d{2}:\d{2}$/', (string) ($hours['from'] ?? '')) || ! preg_match('/^\d{2}:\d{2}$/', (string) ($hours['to'] ?? ''))) {
            return [];
        }

        $open = $day->setTimeFromTimeString($hours['from']);
        $close = $day->setTimeFromTimeString($hours['to']);
        $duration = max(5, $service->duration);
        $step = $duration + max(0, $service->buffer);
        $earliest = CarbonImmutable::now($tz)->addHours(max(0, (int) $config['lead_hours']));
        $taken = Booking::query()
            ->where('service_id', $service->id)
            ->whereIn('status', Booking::HOLDING)
            ->where('starts_at', '<', $close->utc())
            ->where('ends_at', '>', $open->utc())
            ->get(['starts_at', 'ends_at', 'seats']);
        $slots = [];

        for ($start = $open; $start->addMinutes($duration)->lte($close); $start = $start->addMinutes($step)) {
            if ($start->lt($earliest)) {
                continue;
            }

            $end = $start->addMinutes($duration);
            $used = $taken->filter(fn ($b) => $b->starts_at->lt($end) && $b->ends_at->gt($start))->sum('seats');

            if ($used < max(1, $service->capacity)) {
                $slots[] = ['time' => $start->format('H:i'), 'label' => app(\App\Core\Dates\QalamDate::class)->time($start), 'starts_at' => $start->utc()->toIso8601String()];
            }
        }

        return $slots;
    }

    public static function isAvailable(Service $service, CarbonImmutable $start): bool
    {
        $local = $start->setTimezone(Config::timezone());

        // Slots start on whole minutes. A start with seconds (09:00:59) would match the 09:00 slot
        // by its H:i label yet overlap the next slot too, so one booking would block two.
        if ($local->format('s.u') !== '00.000000') {
            return false;
        }

        return collect(self::forDate($service, $local->format('Y-m-d')))->contains(fn ($s) => $s['time'] === $local->format('H:i'));
    }

    public static function days(): array
    {
        $config = Config::get();
        $tz = Config::timezone();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $days = [];

        for ($i = 0; $i <= max(1, min(180, (int) $config['max_days'])); $i++) {
            $day = $today->addDays($i);

            if (self::bookableDay($day, $config) && ! empty($config['hours'][Config::DAYS[$day->dayOfWeek]]['open'])) {
                $days[] = ['date' => $day->format('Y-m-d'), 'label' => qalam_date($day), 'weekday' => __('qalam-bookings::messages.days.'.Config::DAYS[$day->dayOfWeek])];
            }
        }

        return $days;
    }

    private static function bookableDay(CarbonImmutable $day, array $config): bool
    {
        $today = CarbonImmutable::now(Config::timezone())->startOfDay();

        return $day->gte($today)
            && $day->lte($today->addDays(max(1, (int) $config['max_days'])))
            && ! in_array($day->format('Y-m-d'), (array) $config['closed_dates'], true);
    }
}
