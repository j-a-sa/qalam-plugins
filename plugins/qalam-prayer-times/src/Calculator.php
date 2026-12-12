<?php

namespace QalamPrayerTimes;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;

final class Calculator
{
    public const FAJR_ANGLE = 18.5;

    public const SUN_ANGLE = 0.833;

    public function __construct(
        private readonly float $latitude,
        private readonly float $longitude,
        private readonly string $timezone = 'Asia/Riyadh',
        private readonly int $asrFactor = 1,
    ) {}

    public function times(DateTimeImmutable $date): array
    {
        $tz = new DateTimeZone($this->timezone);
        $local = $date->setTimezone($tz)->setTime(12, 0);
        $offset = $tz->getOffset($local) / 3600;
        $jd = $this->julian((int) $local->format('Y'), (int) $local->format('n'), (int) $local->format('j')) - $this->longitude / 360;

        $times = ['fajr' => 5, 'sunrise' => 6, 'dhuhr' => 12, 'asr' => 13, 'maghrib' => 18];

        for ($pass = 0; $pass < 2; $pass++) {
            $times = [
                'fajr' => $this->angleTime(self::FAJR_ANGLE, $times['fajr'] / 24, $jd, -1),
                'sunrise' => $this->angleTime(self::SUN_ANGLE, $times['sunrise'] / 24, $jd, -1),
                'dhuhr' => $this->midDay($times['dhuhr'] / 24, $jd),
                'asr' => $this->asrTime($times['asr'] / 24, $jd),
                'maghrib' => $this->angleTime(self::SUN_ANGLE, $times['maghrib'] / 24, $jd, 1),
            ];
        }

        $adjust = $offset - $this->longitude / 15;
        $result = [];

        foreach ($times as $name => $hours) {
            $result[$name] = $hours + $adjust;
        }

        $result['isha'] = $result['maghrib'] + ($this->isRamadan($local) ? 2 : 1.5);
        $out = [];

        foreach (['fajr', 'sunrise', 'dhuhr', 'asr', 'maghrib', 'isha'] as $name) {
            $minutes = (int) round($result[$name] * 60);
            $out[$name] = $local->setTime(0, 0)->modify(sprintf('%+d minutes', $minutes));
        }

        return $out;
    }

    public function isRamadan(DateTimeImmutable $date): bool
    {
        if (! class_exists(IntlDateFormatter::class)) {
            return false;
        }

        $formatter = new IntlDateFormatter('en_US@calendar=islamic-umalqura', IntlDateFormatter::NONE, IntlDateFormatter::NONE, $this->timezone, IntlDateFormatter::TRADITIONAL, 'M');

        return (int) $formatter->format($date) === 9;
    }

    private function julian(int $year, int $month, int $day): float
    {
        if ($month <= 2) {
            $year--;
            $month += 12;
        }

        $a = intdiv($year, 100);
        $b = 2 - $a + intdiv($a, 4);

        return floor(365.25 * ($year + 4716)) + floor(30.6001 * ($month + 1)) + $day + $b - 1524.5;
    }

    private function sun(float $jd): array
    {
        $d = $jd - 2451545.0;
        $g = $this->fixAngle(357.529 + 0.98560028 * $d);
        $q = $this->fixAngle(280.459 + 0.98564736 * $d);
        $l = $this->fixAngle($q + 1.915 * $this->sin($g) + 0.020 * $this->sin(2 * $g));
        $e = 23.439 - 0.00000036 * $d;
        $ra = $this->atan2($this->cos($e) * $this->sin($l), $this->cos($l)) / 15;

        return [
            'declination' => $this->asin($this->sin($e) * $this->sin($l)),
            'equation' => $q / 15 - $this->fixHour($ra),
        ];
    }

    private function midDay(float $fraction, float $jd): float
    {
        return $this->fixHour(12 - $this->sun($jd + $fraction)['equation']);
    }

    private function angleTime(float $angle, float $fraction, float $jd, int $direction): float
    {
        $declination = $this->sun($jd + $fraction)['declination'];
        $noon = $this->midDay($fraction, $jd);
        $cos = (-$this->sin($angle) - $this->sin($declination) * $this->sin($this->latitude)) / ($this->cos($declination) * $this->cos($this->latitude));
        $t = $this->acos(max(-1, min(1, $cos))) / 15;

        return $noon + $direction * $t;
    }

    private function asrTime(float $fraction, float $jd): float
    {
        $declination = $this->sun($jd + $fraction)['declination'];
        $angle = -$this->acot($this->asrFactor + $this->tan(abs($this->latitude - $declination)));

        return $this->angleTime($angle, $fraction, $jd, 1);
    }

    private function fixAngle(float $a): float
    {
        return $a - 360 * floor($a / 360);
    }

    private function fixHour(float $h): float
    {
        return $h - 24 * floor($h / 24);
    }

    private function sin(float $d): float { return sin(deg2rad($d)); }
    private function cos(float $d): float { return cos(deg2rad($d)); }
    private function tan(float $d): float { return tan(deg2rad($d)); }
    private function asin(float $x): float { return rad2deg(asin($x)); }
    private function acos(float $x): float { return rad2deg(acos($x)); }
    private function atan2(float $y, float $x): float { return rad2deg(atan2($y, $x)); }
    private function acot(float $x): float { return rad2deg(atan(1 / $x)); }
}
