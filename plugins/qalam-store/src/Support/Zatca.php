<?php

namespace QalamStore\Support;

use App\Core\Business\ZatcaTlv;
use DateTimeInterface;

final class Zatca
{
    public static function tlv(string $seller, string $vatNumber, DateTimeInterface $time, int $totalHalalas, int $vatHalalas): string
    {
        $fields = [
            1 => $seller,
            2 => $vatNumber,
            3 => (new \DateTimeImmutable('@'.$time->getTimestamp()))->format('Y-m-d\TH:i:s\Z'),
            4 => Money::decimal($totalHalalas),
            5 => Money::decimal($vatHalalas),
        ];
        return ZatcaTlv::encode(array_map(fn (string $value) => mb_strcut($value, 0, 255, 'UTF-8'), $fields));
    }

    public static function decode(string $base64): array
    {
        return ZatcaTlv::decode($base64);
    }

    public static function qrSvg(string $payload): string
    {
        return QrCode::svg($payload, 4, 4);
    }
}
