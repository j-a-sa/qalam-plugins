<?php

namespace QalamShortLinks\Support;

use InvalidArgumentException;

final class QrCode
{
    private const BLOCKS = [[[1,26,16]],[[1,44,28]],[[1,70,44]],[[2,50,32]],[[2,67,43]],[[4,43,27]],[[4,49,31]],[[2,60,38],[2,61,39]],[[3,58,36],[2,59,37]],[[4,69,43],[1,70,44]],[[1,80,50],[4,81,51]],[[6,58,36],[2,59,37]],[[8,59,37],[1,60,38]],[[4,64,40],[5,65,41]],[[5,65,41],[5,66,42]],[[7,73,45],[3,74,46]],[[10,74,46],[1,75,47]],[[9,69,43],[4,70,44]],[[3,70,44],[11,71,45]],[[3,67,41],[13,68,42]],[[17,68,42]],[[17,74,46]],[[4,75,47],[14,76,48]],[[6,73,45],[14,74,46]],[[8,75,47],[13,76,48]],[[19,74,46],[4,75,47]],[[22,73,45],[3,74,46]],[[3,73,45],[23,74,46]],[[21,73,45],[7,74,46]],[[19,75,47],[10,76,48]],[[2,74,46],[29,75,47]],[[10,74,46],[23,75,47]],[[14,74,46],[21,75,47]],[[14,74,46],[23,75,47]],[[12,75,47],[26,76,48]],[[6,75,47],[34,76,48]],[[29,74,46],[14,75,47]],[[13,74,46],[32,75,47]],[[40,75,47],[7,76,48]],[[18,75,47],[31,76,48]]];

    private const ALIGN = [[],[6,18],[6,22],[6,26],[6,30],[6,34],[6,22,38],[6,24,42],[6,26,46],[6,28,50],[6,30,54],[6,32,58],[6,34,62],[6,26,46,66],[6,26,48,70],[6,26,50,74],[6,30,54,78],[6,30,56,82],[6,30,58,86],[6,34,62,90],[6,28,50,72,94],[6,26,50,74,98],[6,30,54,78,102],[6,28,54,80,106],[6,32,58,84,110],[6,30,58,86,114],[6,34,62,90,118],[6,26,50,74,98,122],[6,30,54,78,102,126],[6,26,52,78,104,130],[6,30,56,82,108,134],[6,34,60,86,112,138],[6,30,58,86,114,142],[6,34,62,90,118,146],[6,30,54,78,102,126,150],[6,24,50,76,102,128,154],[6,28,54,80,106,132,158],[6,32,58,84,110,136,162],[6,26,54,82,110,138,166],[6,30,58,86,114,142,170]];

    private const REMAINDER = [0, 7, 7, 7, 7, 7, 0, 0, 0, 0, 0, 0, 0, 3, 3, 3, 3, 3, 3, 3, 4, 4, 4, 4, 4, 4, 4, 3, 3, 3, 3, 3, 3, 3, 0, 0, 0, 0, 0, 0];

    private array $modules = [];

    private array $reserved = [];

    private int $size = 0;

    private static array $exp = [];

    private static array $log = [];

    public static function matrix(string $data, ?int $forceMask = null): array
    {
        return (new self)->encode($data, $forceMask);
    }

    public static function svg(string $data, int $scale = 4, int $quiet = 4, string $color = '#000'): string
    {
        $matrix = self::matrix($data);
        $count = count($matrix);
        $size = ($count + $quiet * 2) * $scale;
        $path = '';

        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M'.(($x + $quiet) * $scale).' '.(($y + $quiet) * $scale).'h'.$scale.'v'.$scale.'h-'.$scale.'z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" width="'.$size.'" height="'.$size.'" shape-rendering="crispEdges" role="img"><rect width="100%" height="100%" fill="#fff"/><path fill="'.htmlspecialchars($color, ENT_QUOTES).'" d="'.$path.'"/></svg>';
    }

    private function encode(string $data, ?int $forceMask): array
    {
        self::tables();
        $version = $this->version(strlen($data));
        $codewords = $this->codewords($data, $version);
        $this->size = $version * 4 + 17;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->reserved = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->functionPatterns($version);
        $this->placeData($codewords, self::REMAINDER[$version - 1]);

        $best = null;
        $bestScore = PHP_INT_MAX;
        $base = $this->modules;

        foreach ($forceMask === null ? range(0, 7) : [$forceMask] as $mask) {
            $this->modules = $base;
            $this->applyMask($mask);
            $this->formatBits($mask);

            if ($version >= 7) {
                $this->versionBits($version);
            }

            $score = $forceMask === null ? $this->penalty() : 0;

            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $this->modules;
            }
        }

        return array_map(fn ($row) => array_map(fn ($v) => $v ? 1 : 0, $row), $best);
    }

    private function version(int $length): int
    {
        foreach (self::BLOCKS as $index => $groups) {
            $capacity = array_sum(array_map(fn ($g) => $g[0] * $g[2], $groups));
            $bits = 4 + ($index + 1 <= 9 ? 8 : 16) + $length * 8;

            if ($bits <= $capacity * 8) {
                return $index + 1;
            }
        }

        throw new InvalidArgumentException('Data too long for a QR code');
    }

    private function codewords(string $data, int $version): array
    {
        $groups = self::BLOCKS[$version - 1];
        $capacity = array_sum(array_map(fn ($g) => $g[0] * $g[2], $groups));
        $bits = '0100'.str_pad(decbin(strlen($data)), $version <= 9 ? 8 : 16, '0', STR_PAD_LEFT);

        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $bytes = array_map('bindec', str_split($bits, 8));

        for ($i = 0; count($bytes) < $capacity; $i++) {
            $bytes[] = $i % 2 === 0 ? 0xEC : 0x11;
        }

        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;

        foreach ($groups as [$count, $total, $dataCount]) {
            for ($b = 0; $b < $count; $b++) {
                $block = array_slice($bytes, $offset, $dataCount);
                $offset += $dataCount;
                $dataBlocks[] = $block;
                $ecBlocks[] = $this->reedSolomon($block, $total - $dataCount);
            }
        }

        $result = [];
        $maxData = max(array_map('count', $dataBlocks));

        for ($i = 0; $i < $maxData; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        $maxEc = max(array_map('count', $ecBlocks));

        for ($i = 0; $i < $maxEc; $i++) {
            foreach ($ecBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    private static function tables(): void
    {
        if (self::$exp !== []) {
            return;
        }

        $x = 1;

        for ($i = 0; $i < 255; $i++) {
            self::$exp[$i] = $x;
            self::$log[$x] = $i;
            $x <<= 1;

            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }

        for ($i = 255; $i < 512; $i++) {
            self::$exp[$i] = self::$exp[$i - 255];
        }
    }

    private function multiply(int $a, int $b): int
    {
        return $a === 0 || $b === 0 ? 0 : self::$exp[self::$log[$a] + self::$log[$b]];
    }

    private function reedSolomon(array $data, int $degree): array
    {
        $generator = [1];

        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($generator) + 1, 0);

            foreach ($generator as $j => $coefficient) {
                $next[$j] ^= $coefficient;
                $next[$j + 1] ^= $this->multiply($coefficient, self::$exp[$i]);
            }

            $generator = $next;
        }

        $remainder = array_merge($data, array_fill(0, $degree, 0));

        for ($i = 0; $i < count($data); $i++) {
            $factor = $remainder[$i];

            if ($factor !== 0) {
                for ($j = 1; $j < count($generator); $j++) {
                    $remainder[$i + $j] ^= $this->multiply($generator[$j], $factor);
                }
            }
        }

        return array_slice($remainder, count($data));
    }

    private function set(int $x, int $y, bool $dark, bool $reserve = true): void
    {
        $this->modules[$y][$x] = $dark;

        if ($reserve) {
            $this->reserved[$y][$x] = true;
        }
    }

    private function functionPatterns(int $version): void
    {
        foreach ([[0, 0], [$this->size - 7, 0], [0, $this->size - 7]] as [$fx, $fy]) {
            for ($dy = -1; $dy <= 7; $dy++) {
                for ($dx = -1; $dx <= 7; $dx++) {
                    $x = $fx + $dx;
                    $y = $fy + $dy;

                    if ($x < 0 || $y < 0 || $x >= $this->size || $y >= $this->size) {
                        continue;
                    }

                    $inside = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
                    $dark = $inside && ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6 || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4));
                    $this->set($x, $y, $dark);
                }
            }
        }

        for ($i = 8; $i < $this->size - 8; $i++) {
            $this->set($i, 6, $i % 2 === 0);
            $this->set(6, $i, $i % 2 === 0);
        }

        $positions = self::ALIGN[$version - 1];
        $last = count($positions) - 1;

        foreach ($positions as $i => $cy) {
            foreach ($positions as $j => $cx) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }

                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }

        for ($i = 0; $i < 9; $i++) {
            $this->reserved[8][$i] = true;
            $this->reserved[$i][8] = true;
        }

        for ($i = 0; $i < 8; $i++) {
            $this->reserved[8][$this->size - 1 - $i] = true;
            $this->reserved[$this->size - 1 - $i][8] = true;
        }

        $this->set(8, $this->size - 8, true);

        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $this->reserved[$i][$this->size - 11 + $j] = true;
                    $this->reserved[$this->size - 11 + $j][$i] = true;
                }
            }
        }
    }

    private function placeData(array $codewords, int $remainder): void
    {
        $bits = '';

        foreach ($codewords as $byte) {
            $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', $remainder);
        $index = 0;
        $upward = true;

        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }

            for ($vertical = 0; $vertical < $this->size; $vertical++) {
                $y = $upward ? $this->size - 1 - $vertical : $vertical;

                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;

                    if (! $this->reserved[$y][$x]) {
                        $this->modules[$y][$x] = isset($bits[$index]) && $bits[$index] === '1';
                        $index++;
                    }
                }
            }

            $upward = ! $upward;
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->reserved[$y][$x]) {
                    continue;
                }

                $flip = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    7 => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
                };

                if ($flip) {
                    $this->modules[$y][$x] = ! $this->modules[$y][$x];
                }
            }
        }
    }

    private function formatBits(int $mask): void
    {
        $data = (0b00 << 3) | $mask;
        $rem = $data;

        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }

        $bits = (($data << 10) | $rem) ^ 0x5412;

        for ($i = 0; $i <= 5; $i++) {
            $this->modules[$i][8] = (($bits >> $i) & 1) === 1;
        }

        $this->modules[7][8] = (($bits >> 6) & 1) === 1;
        $this->modules[8][8] = (($bits >> 7) & 1) === 1;
        $this->modules[8][7] = (($bits >> 8) & 1) === 1;

        for ($i = 9; $i < 15; $i++) {
            $this->modules[8][14 - $i] = (($bits >> $i) & 1) === 1;
        }

        for ($i = 0; $i < 8; $i++) {
            $this->modules[8][$this->size - 1 - $i] = (($bits >> $i) & 1) === 1;
        }

        for ($i = 8; $i < 15; $i++) {
            $this->modules[$this->size - 15 + $i][8] = (($bits >> $i) & 1) === 1;
        }

        $this->modules[$this->size - 8][8] = true;
    }

    private function versionBits(int $version): void
    {
        $rem = $version;

        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }

        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->modules[$b][$a] = $dark;
            $this->modules[$a][$b] = $dark;
        }
    }

    private function penalty(): int
    {
        $n = $this->size;
        $m = $this->modules;
        $score = 0;

        for ($y = 0; $y < $n; $y++) {
            foreach ([true, false] as $rows) {
                $run = 1;

                for ($x = 1; $x < $n; $x++) {
                    $current = $rows ? $m[$y][$x] : $m[$x][$y];
                    $previous = $rows ? $m[$y][$x - 1] : $m[$x - 1][$y];

                    if ($current === $previous) {
                        $run++;
                    } else {
                        $score += $run >= 5 ? $run - 2 : 0;
                        $run = 1;
                    }
                }

                $score += $run >= 5 ? $run - 2 : 0;
            }
        }

        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $c = $m[$y][$x];

                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }

        $patterns = [[1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0], [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1]];

        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x <= $n - 11; $x++) {
                foreach ($patterns as $pattern) {
                    $row = true;
                    $col = true;

                    for ($k = 0; $k < 11; $k++) {
                        $row = $row && (int) $m[$y][$x + $k] === $pattern[$k];
                        $col = $col && (int) $m[$x + $k][$y] === $pattern[$k];
                    }

                    $score += ($row ? 40 : 0) + ($col ? 40 : 0);
                }
            }
        }

        $dark = 0;

        foreach ($m as $row) {
            $dark += count(array_filter($row));
        }

        return $score + intdiv(abs($dark * 20 - $n * $n * 10), $n * $n) * 10;
    }
}
