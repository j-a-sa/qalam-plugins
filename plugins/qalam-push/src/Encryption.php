<?php

namespace QalamPush;

use RuntimeException;

class Encryption
{
    public const RECORD_SIZE = 4096;

    public static function encrypt(string $payload, string $p256dh, string $auth): string
    {
        $receiver = Vapid::unb64($p256dh);
        $secret = Vapid::unb64($auth);

        if (strlen($receiver) !== 65 || $receiver[0] !== "\x04" || strlen($secret) !== 16) {
            throw new RuntimeException('The subscriber keys are not valid.');
        }

        $local = Vapid::newKey();
        $sender = Vapid::point($local);
        $shared = openssl_pkey_derive(Vapid::publicFromPoint($receiver), $local);

        if ($shared === false) {
            throw new RuntimeException('The shared secret could not be derived.');
        }

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$receiver.$sender, $secret);
        $salt = random_bytes(16);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        if ($cipher === false) {
            throw new RuntimeException('The message could not be encrypted.');
        }

        return $salt.pack('N', self::RECORD_SIZE).chr(65).$sender.$cipher.$tag;
    }
}
