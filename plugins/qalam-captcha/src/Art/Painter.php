<?php

namespace QalamCaptcha\Art;

/**
 * Draws a short code with jittered, rotated strokes and noise. PNG through GD when available
 * (no text or paths for a bot to read), otherwise an SVG of the same strokes.
 */
final class Painter
{
    public const HEIGHT = 64;

    public const CELL = 34;

    public static function dataUri(string $text): string
    {
        $chars = mb_str_split($text);
        $width = self::CELL * count($chars) + 28;
        $scene = self::scene($chars, $width);

        if (function_exists('imagecreatetruecolor') && function_exists('imagepng')) {
            $png = self::png($scene, $width);

            if ($png !== null) {
                return 'data:image/png;base64,'.base64_encode($png);
            }
        }

        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($scene, $width));
    }

    /** @return array{glyphs: list<array{color: array{int,int,int}, width: float, lines: list<list<array{float,float}>>}>, noise: list<array{color: array{int,int,int}, width: float, points: list<array{float,float}>}>, dots: list<array{float,float,array{int,int,int}}>} */
    private static function scene(array $chars, int $width): array
    {
        $glyphs = [];
        $x = 14.0;

        foreach ($chars as $char) {
            $w = self::CELL * (random_int(58, 72) / 100);
            $h = self::HEIGHT * (random_int(52, 66) / 100);
            $ox = $x + (self::CELL - $w) / 2 + random_int(-3, 3);
            $oy = (self::HEIGHT - $h) / 2 + random_int(-5, 5);
            $angle = deg2rad(random_int(-24, 24));
            $skew = random_int(-18, 18) / 100;
            $cx = $ox + $w / 2;
            $cy = $oy + $h / 2;
            $lines = [];

            foreach (Glyphs::strokes($char) as $stroke) {
                $line = [];

                foreach ($stroke as [$px, $py]) {
                    $gx = $ox + ($px + $skew * ($py - .5)) * $w + random_int(-10, 10) / 10;
                    $gy = $oy + $py * $h + random_int(-10, 10) / 10;
                    $dx = $gx - $cx;
                    $dy = $gy - $cy;
                    $line[] = [$cx + $dx * cos($angle) - $dy * sin($angle), $cy + $dx * sin($angle) + $dy * cos($angle)];
                }

                $lines[] = $line;
            }

            $glyphs[] = ['color' => [random_int(10, 90), random_int(30, 90), random_int(40, 110)], 'width' => random_int(26, 36) / 10, 'lines' => $lines];
            $x += self::CELL;
        }

        $noise = [];

        for ($i = 0, $n = random_int(5, 7); $i < $n; $i++) {
            $points = [];
            $y = random_int(4, self::HEIGHT - 4);
            $amp = random_int(4, 16);
            $phase = random_int(0, 628) / 100;
            $freq = random_int(8, 30) / 1000;

            for ($px = 0; $px <= $width; $px += 6) {
                $points[] = [(float) $px, $y + $amp * sin($px * $freq + $phase)];
            }

            $dark = $i < 2;
            $noise[] = ['color' => $dark ? [random_int(40, 110), random_int(50, 110), random_int(60, 130)] : [random_int(140, 200), random_int(150, 205), random_int(160, 215)], 'width' => $dark ? 1.6 : random_int(10, 22) / 10, 'points' => $points];
        }

        $dots = [];

        for ($i = 0; $i < (int) ($width * 0.9); $i++) {
            $dots[] = [(float) random_int(0, $width), (float) random_int(0, self::HEIGHT), [random_int(90, 200), random_int(100, 200), random_int(110, 210)]];
        }

        return ['glyphs' => $glyphs, 'noise' => $noise, 'dots' => $dots];
    }

    private static function png(array $scene, int $width): ?string
    {
        $image = @imagecreatetruecolor($width, self::HEIGHT);

        if ($image === false) {
            return null;
        }

        imagefill($image, 0, 0, imagecolorallocate($image, random_int(236, 248), random_int(238, 250), random_int(240, 252)));

        foreach ($scene['dots'] as [$x, $y, $c]) {
            imagesetpixel($image, (int) $x, (int) $y, imagecolorallocate($image, ...$c));
        }

        foreach ($scene['noise'] as $i => $curve) {
            if ($i >= 2) {
                self::polyline($image, $curve['points'], $curve['color'], $curve['width']);
            }
        }

        foreach ($scene['glyphs'] as $glyph) {
            foreach ($glyph['lines'] as $line) {
                self::polyline($image, $line, $glyph['color'], $glyph['width']);
            }
        }

        foreach (array_slice($scene['noise'], 0, 2) as $curve) {
            self::polyline($image, $curve['points'], $curve['color'], $curve['width']);
        }

        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png !== '' ? $png : null;
    }

    private static function polyline($image, array $points, array $rgb, float $width): void
    {
        $color = imagecolorallocate($image, ...$rgb);
        $radius = max(1, (int) round($width / 2));

        for ($i = 1, $n = count($points); $i < $n; $i++) {
            [$x1, $y1] = $points[$i - 1];
            [$x2, $y2] = $points[$i];
            $steps = max(1, (int) ceil(max(abs($x2 - $x1), abs($y2 - $y1))));

            for ($s = 0; $s <= $steps; $s++) {
                $t = $s / $steps;
                imagefilledellipse($image, (int) round($x1 + ($x2 - $x1) * $t), (int) round($y1 + ($y2 - $y1) * $t), $radius * 2, $radius * 2, $color);
            }
        }
    }

    private static function svg(array $scene, int $width): string
    {
        $rgb = fn (array $c) => sprintf('#%02x%02x%02x', ...$c);
        $path = fn (array $points) => implode(' ', array_map(fn ($p) => round($p[0], 1).','.round($p[1], 1), $points));
        $out = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.self::HEIGHT.'" viewBox="0 0 '.$width.' '.self::HEIGHT.'">';
        $out .= '<rect width="100%" height="100%" fill="'.$rgb([random_int(236, 248), random_int(238, 250), random_int(240, 252)]).'"/>';
        $out .= '<g fill="none" stroke-linecap="round" stroke-linejoin="round">';

        foreach ($scene['dots'] as [$x, $y, $c]) {
            $out .= '<rect x="'.$x.'" y="'.$y.'" width="1" height="1" fill="'.$rgb($c).'"/>';
        }

        $lines = [];

        foreach (array_slice($scene['noise'], 2) as $curve) {
            $lines[] = '<polyline points="'.$path($curve['points']).'" stroke="'.$rgb($curve['color']).'" stroke-width="'.$curve['width'].'"/>';
        }

        foreach ($scene['glyphs'] as $glyph) {
            foreach ($glyph['lines'] as $line) {
                $lines[] = '<polyline points="'.$path($line).'" stroke="'.$rgb($glyph['color']).'" stroke-width="'.$glyph['width'].'"/>';
            }
        }

        foreach (array_slice($scene['noise'], 0, 2) as $curve) {
            $lines[] = '<polyline points="'.$path($curve['points']).'" stroke="'.$rgb($curve['color']).'" stroke-width="'.$curve['width'].'"/>';
        }

        return $out.implode('', $lines).'</g></svg>';
    }
}
