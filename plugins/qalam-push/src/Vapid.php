<?php

namespace QalamPush;

use App\Core\Security\Secrets;
use App\Core\Settings\Settings;
use OpenSSLAsymmetricKey;
use RuntimeException;

class Vapid
{
    public const SETTING = 'qalam-push.vapid';

    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function ensure(): void
    {
        if (self::publicKey() === null || self::privateKey() === null) {
            self::generate();
        }
    }

    public static function generate(): void
    {
        $key = self::newKey();

        if (! openssl_pkey_export($key, $pem, null, self::config())) {
            throw new RuntimeException('The push keys could not be created.');
        }

        app(Settings::class)->set(self::SETTING, ['public' => self::b64(self::point($key)), 'private' => Secrets::encrypt($pem)]);
    }

    public static function forget(): void
    {
        app(Settings::class)->set(self::SETTING, []);
    }

    public static function publicKey(): ?string
    {
        $stored = app(Settings::class)->get(self::SETTING);
        $public = is_array($stored) ? ($stored['public'] ?? null) : null;

        return is_string($public) && strlen(self::unb64($public)) === 65 ? $public : null;
    }

    public static function privateKey(): ?OpenSSLAsymmetricKey
    {
        $stored = app(Settings::class)->get(self::SETTING);
        $pem = is_array($stored) ? Secrets::decrypt($stored['private'] ?? null) : null;

        return is_string($pem) ? (openssl_pkey_get_private($pem) ?: null) : null;
    }

    public static function header(string $endpoint, string $subject): string
    {
        $key = self::privateKey();
        $public = self::publicKey();

        if (! $key || ! $public) {
            throw new RuntimeException('The push keys are missing.');
        }

        $parts = parse_url($endpoint);
        $audience = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $unsigned = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.self::b64(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => $subject], JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($unsigned, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The push request could not be signed.');
        }

        return 'vapid t='.$unsigned.'.'.self::b64(self::derToRaw($der)).', k='.$public;
    }

    public static function newKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC] + self::config());

        if ($key === false) {
            throw new RuntimeException('An elliptic curve key could not be created.');
        }

        return $key;
    }

    public static function point(OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    public static function publicFromPoint(string $point): OpenSSLAsymmetricKey
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::SPKI_PREFIX).$point), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);

        if ($key === false) {
            throw new RuntimeException('The subscriber key is not valid.');
        }

        return $key;
    }

    public static function derToRaw(string $der): string
    {
        $offset = 2;

        if ((ord($der[1]) & 0x80) !== 0) {
            $offset += ord($der[1]) & 0x7F;
        }

        $raw = '';

        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $raw .= str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), false);
    }

    private static function config(): array
    {
        $file = getenv('OPENSSL_CONF');

        return is_string($file) && is_file($file) ? ['config' => $file] : [];
    }
}
