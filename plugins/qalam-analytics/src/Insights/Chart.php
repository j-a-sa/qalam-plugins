<?php

namespace QalamAnalytics\Insights;

final class Chart
{
    public const WIDTH = 600;

    public const HEIGHT = 140;

    public static function points(array $values, ?float $max = null): string
    {
        $values = array_values(array_map('floatval', $values));
        $count = count($values);

        if ($count === 0) {
            return '';
        }

        $max = max($max ?? max($values), 1);
        $step = $count > 1 ? self::WIDTH / ($count - 1) : 0;

        return implode(' ', array_map(
            fn ($v, $i) => round($i * $step, 1).','.round(self::HEIGHT - ($v / $max) * (self::HEIGHT - 8) - 4, 1),
            $values,
            array_keys($values),
        ));
    }

    public static function area(array $values, ?float $max = null): string
    {
        $points = self::points($values, $max);

        return $points === '' ? '' : '0,'.self::HEIGHT.' '.$points.' '.self::WIDTH.','.self::HEIGHT;
    }

    public static function number(int|float $value): string
    {
        return match (true) {
            $value >= 1_000_000 => round($value / 1_000_000, 1).'M',
            $value >= 10_000 => round($value / 1000, 1).'K',
            default => number_format($value, is_float($value) && floor($value) != $value ? 1 : 0),
        };
    }

    public static function duration(int $seconds): string
    {
        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
