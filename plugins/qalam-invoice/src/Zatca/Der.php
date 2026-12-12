<?php

namespace QalamInvoice\Zatca;

use InvalidArgumentException;

final class Der
{
    public static function read(string $bin, int $pos): array
    {
        if ($pos + 2 > strlen($bin)) {
            throw new InvalidArgumentException('Truncated DER.');
        }

        $tag = ord($bin[$pos]);
        $length = ord($bin[$pos + 1]);
        $header = 2;

        if ($length & 0x80) {
            $bytes = $length & 0x7F;

            if ($bytes < 1 || $bytes > 4 || $pos + 2 + $bytes > strlen($bin)) {
                throw new InvalidArgumentException('Invalid DER length.');
            }

            $length = 0;

            for ($i = 0; $i < $bytes; $i++) {
                $length = ($length << 8) | ord($bin[$pos + 2 + $i]);
            }

            $header += $bytes;
        }

        if ($pos + $header + $length > strlen($bin)) {
            throw new InvalidArgumentException('Truncated DER.');
        }

        return [$tag, $pos + $header, $length, $pos, $header + $length];
    }

    public static function children(string $bin, int $start, int $length): array
    {
        $items = [];
        $pos = $start;
        $end = $start + $length;

        while ($pos < $end) {
            $item = self::read($bin, $pos);
            $items[] = $item;
            $pos += $item[4];
        }

        return $items;
    }

    public static function oid(string $bytes): string
    {
        if ($bytes === '') {
            return '';
        }

        $first = ord($bytes[0]);
        $parts = [intdiv($first, 40), $first % 40];
        $value = 0;

        for ($i = 1; $i < strlen($bytes); $i++) {
            $byte = ord($bytes[$i]);
            $value = ($value << 7) | ($byte & 0x7F);

            if (! ($byte & 0x80)) {
                $parts[] = $value;
                $value = 0;
            }
        }

        return implode('.', $parts);
    }

    public static function decimal(string $bytes): string
    {
        $digits = array_values(unpack('C*', $bytes) ?: [0]);
        $result = '';

        while ($digits !== []) {
            $remainder = 0;
            $next = [];

            foreach ($digits as $digit) {
                $value = ($remainder << 8) + $digit;
                $quotient = intdiv($value, 10);
                $remainder = $value % 10;

                if ($next !== [] || $quotient > 0) {
                    $next[] = $quotient;
                }
            }

            $result = $remainder.$result;
            $digits = $next;
        }

        return ltrim($result, '0') ?: '0';
    }
}
