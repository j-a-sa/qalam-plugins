<?php

namespace QalamAnalytics\Insights;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class Google
{
    public const SCOPES = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public static function jwt(array $account, ?int $now = null): string
    {
        $now ??= now()->getTimestamp();
        $encode = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $header = $encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $encode((string) json_encode([
            'iss' => $account['client_email'],
            'scope' => self::SCOPES,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $key = openssl_pkey_get_private((string) $account['private_key']);

        if ($key === false || ! openssl_sign($header.'.'.$claims, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException(__('qalam-analytics::insights.bad_key'));
        }

        return $header.'.'.$claims.'.'.$encode($signature);
    }

    public static function token(): string
    {
        $account = Config::account() ?? throw new RuntimeException(__('qalam-analytics::insights.not_connected'));
        $cacheKey = 'qalam-insights:token:'.sha1($account['client_email'].($account['private_key_id'] ?? ''));

        return Cache::remember($cacheKey, 3000, function () use ($account) {
            $response = Http::timeout(15)->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => self::jwt($account),
            ]);

            return $response->successful() && filled($response->json('access_token'))
                ? (string) $response->json('access_token')
                : throw new RuntimeException(self::error($response->json(), $response->status()));
        });
    }

    public static function post(string $url, array $body): array
    {
        $response = Http::timeout(30)->acceptJson()->withToken(self::token())->post($url, $body);

        if (! $response->successful()) {
            throw new RuntimeException(self::error($response->json(), $response->status()));
        }

        return (array) $response->json();
    }

    public static function error(mixed $json, int $status): string
    {
        $message = is_array($json) ? ($json['error']['message'] ?? $json['error_description'] ?? (is_string($json['error'] ?? null) ? $json['error'] : null)) : null;

        return 'Google ('.$status.'): '.($message ?: __('qalam-analytics::insights.unknown_error'));
    }
}
