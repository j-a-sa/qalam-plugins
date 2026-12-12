<?php

namespace QalamSocialLogin;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * OpenID Connect sign-in (authorization code + PKCE) with Google, a personal Microsoft account or Apple.
 * The ID token comes straight from the provider's token endpoint over TLS, so its claims are
 * checked but its signature is not (OpenID Connect Core 3.1.3.7, item 6).
 *
 * Microsoft is limited to personal accounts (the "consumers" tenant): Microsoft verifies their
 * email addresses, while work or school accounts can carry addresses nobody verified.
 *
 * Apple posts its answer back (form_post, needed for the email and name scopes), takes no PKCE and wants
 * a client secret that is a short-lived ES256 token signed with the site's Apple key (see appleSecret()).
 */
final class Oidc
{
    public const MICROSOFT_CONSUMERS = '9188040d-6c67-4c5b-b112-36a304b66dad';

    public const PROVIDERS = [
        'google' => [
            'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token' => 'https://oauth2.googleapis.com/token',
            'issuers' => ['https://accounts.google.com', 'accounts.google.com'],
            'verified_claim' => true,
        ],
        'microsoft' => [
            'authorize' => 'https://login.microsoftonline.com/consumers/oauth2/v2.0/authorize',
            'token' => 'https://login.microsoftonline.com/consumers/oauth2/v2.0/token',
            'issuers' => ['https://login.microsoftonline.com/'.self::MICROSOFT_CONSUMERS.'/v2.0'],
            'verified_claim' => false,
        ],
        'apple' => [
            'authorize' => 'https://appleid.apple.com/auth/authorize',
            'token' => 'https://appleid.apple.com/auth/token',
            'issuers' => ['https://appleid.apple.com'],
            'verified_claim' => true,
        ],
    ];

    private array $provider;

    public function __construct(private readonly string $name, private readonly string $clientId, private readonly string $clientSecret)
    {
        $this->provider = self::PROVIDERS[$name];
    }

    public function authorizeUrl(string $redirect, string $state, string $nonce, string $verifier): string
    {
        $query = [
            'client_id' => $this->clientId,
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::challenge($verifier),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ];

        if ($this->name === 'apple') {
            unset($query['code_challenge'], $query['code_challenge_method'], $query['prompt']);
            $query['scope'] = 'name email';
            $query['response_mode'] = 'form_post';
        }

        return $this->provider['authorize'].'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public static function challenge(string $verifier): string
    {
        return self::base64url(hash('sha256', $verifier, true));
    }

    /** @return array{sub: string, email: string, name: string}|null */
    public function identity(string $code, string $redirect, string $verifier, string $nonce): ?array
    {
        $form = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirect,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'code_verifier' => $verifier,
        ];

        if ($this->name === 'apple') {
            unset($form['code_verifier']);
        }

        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(10)->withoutRedirecting()->post($this->provider['token'], $form);
        } catch (Throwable $e) {
            Log::warning('Social sign-in: token request failed', ['provider' => $this->name, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Social sign-in: token request refused', ['provider' => $this->name, 'status' => $response->status(), 'error' => (string) $response->json('error')]);

            return null;
        }

        $claims = self::claims((string) $response->json('id_token'));

        if ($claims === null || ! $this->valid($claims, $nonce)) {
            Log::warning('Social sign-in: ID token rejected', ['provider' => $this->name]);

            return null;
        }

        return [
            'sub' => $claims['sub'],
            'email' => mb_strtolower(trim($claims['email'])),
            'name' => trim(is_string($claims['name'] ?? null) ? $claims['name'] : ''),
        ];
    }

    /**
     * Apple's client secret: an ES256 token from the team, for the Services ID, signed with the private key
     * (.p8) whose ID is $keyId. Valid for an hour; a new one is made for every sign-in. Null for a bad key.
     */
    public static function appleSecret(string $teamId, string $keyId, string $clientId, string $privateKey): ?string
    {
        $body = preg_replace('/-----[A-Z ]+-----|\\s+/', '', $privateKey) ?? '';
        $key = @openssl_pkey_get_private("-----BEGIN PRIVATE KEY-----\n".chunk_split($body, 64, "\n").'-----END PRIVATE KEY-----');

        if ($key === false) {
            return null;
        }

        $input = self::base64url((string) json_encode(['alg' => 'ES256', 'kid' => $keyId]))
            .'.'.self::base64url((string) json_encode(['iss' => $teamId, 'iat' => time(), 'exp' => time() + 3600, 'aud' => 'https://appleid.apple.com', 'sub' => $clientId]));

        if (! openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $raw = self::rawSignature($der);

        return $raw === null ? null : $input.'.'.self::base64url($raw);
    }

    /** OpenSSL's DER ECDSA signature (SEQUENCE of two INTEGERs) as the 64 bytes r || s that JWS wants. */
    private static function rawSignature(string $der): ?string
    {
        if (! preg_match('/^\x30.{1,2}\x02(.)/s', $der)) {
            return null;
        }

        $offset = ord($der[1]) & 0x80 ? 3 : 2;
        $parts = [];

        for ($i = 0; $i < 2; $i++) {
            if (($der[$offset] ?? '') !== "\x02") {
                return null;
            }

            $length = ord($der[$offset + 1]);
            $parts[] = str_pad(ltrim(substr($der, $offset + 2, $length), "\x00"), 32, "\x00", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return strlen($parts[0]) === 32 && strlen($parts[1]) === 32 ? $parts[0].$parts[1] : null;
    }

    public static function claims(string $jwt): ?array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return null;
        }

        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);

        return is_array($claims) ? $claims : null;
    }

    private function valid(array $claims, string $nonce): bool
    {
        $verified = $this->provider['verified_claim']
            ? in_array($claims['email_verified'] ?? false, [true, 'true'], true)
            : ($claims['tid'] ?? null) === self::MICROSOFT_CONSUMERS;

        return in_array($claims['iss'] ?? null, $this->provider['issuers'], true)
            && (($claims['aud'] ?? null) === $this->clientId || ($claims['aud'] ?? null) === [$this->clientId])
            && (! isset($claims['azp']) || $claims['azp'] === $this->clientId)
            && is_int($claims['exp'] ?? null) && $claims['exp'] > time()
            && is_string($claims['nonce'] ?? null) && $nonce !== '' && hash_equals($nonce, $claims['nonce'])
            && $verified
            && is_string($claims['sub'] ?? null) && $claims['sub'] !== ''
            && is_string($claims['email'] ?? null) && filter_var($claims['email'], FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
