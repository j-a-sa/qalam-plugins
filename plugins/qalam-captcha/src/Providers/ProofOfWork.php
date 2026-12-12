<?php

namespace QalamCaptcha\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The browser finds the number n for which SHA-256(salt + n) equals the challenge. The challenge is
 * signed, expires, and is accepted once, so solving costs a visitor a moment and a bot real CPU per post.
 */
class ProofOfWork extends LocalProvider
{
    public const LEVELS = ['low' => 50000, 'medium' => 150000, 'high' => 500000];

    public function maxNumber(): int
    {
        return self::LEVELS[(string) $this->setting('pow_difficulty', 'medium')] ?? self::LEVELS['medium'];
    }

    public function challenge(): array
    {
        $max = $this->maxNumber();
        $salt = bin2hex(random_bytes(12)).'?expires='.(now()->timestamp + self::TTL);
        $challenge = hash('sha256', $salt.random_int(0, $max));

        return [
            'algorithm' => 'SHA-256',
            'challenge' => $challenge,
            'salt' => $salt,
            'maxnumber' => $max,
            'signature' => hash_hmac('sha256', $challenge, self::key()),
        ];
    }

    public function verify(Request $request, string $context): string
    {
        $raw = $request->input('qalam_captcha');

        if (! is_string($raw) || $raw === '' || strlen($raw) > 2048) {
            return self::MISSING;
        }

        $data = json_decode((string) base64_decode($raw, true), true);

        if (! is_array($data)) {
            return self::FAILED;
        }

        $challenge = $data['challenge'] ?? null;
        $salt = $data['salt'] ?? null;
        $number = $data['number'] ?? null;
        $signature = $data['signature'] ?? null;

        if (! is_string($challenge) || ! is_string($salt) || ! is_string($signature) || ! is_int($number) || $number < 0
            || ! preg_match('/^[a-f0-9]{24}\?expires=(\d{10,})$/', $salt, $m) || (int) $m[1] < now()->timestamp) {
            return self::FAILED;
        }

        if (! hash_equals(hash_hmac('sha256', $challenge, self::key()), $signature) || ! hash_equals($challenge, hash('sha256', $salt.$number))) {
            return self::FAILED;
        }

        return Cache::add('qalam-captcha:pow:'.$challenge, 1, self::TTL + 60) ? self::PASSED : self::FAILED;
    }
}
