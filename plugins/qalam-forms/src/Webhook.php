<?php

namespace QalamForms;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use QalamForms\Models\Form;
use Throwable;

/**
 * Sends each submission as JSON to the form's webhook (Zapier, Make, n8n, a CRM...) after the visitor
 * has their answer. Receivers can check X-Qalam-Signature: HMAC-SHA256 of "{timestamp}.{body}"
 * with the form's webhook secret. Only HTTPS addresses on the public internet are called.
 */
final class Webhook
{
    public static function dispatch(Form $form, array $data, ?string $page, ?\QalamForms\Models\Submission $submission = null): void
    {
        $url = trim((string) $form->webhook_url);

        if ($url === '') {
            return;
        }

        $payload = [
            'form' => ['name' => $form->name, 'slug' => $form->slug],
            'submitted_at' => now()->toIso8601String(),
            'page_url' => $page,
            'fields' => array_map(fn (array $item) => ['label' => $item['label'], 'value' => $item['value']], $data),
        ];

        if ($submission?->payment_status !== null) {
            $payload['payment'] = [
                'status' => $submission->payment_status,
                'amount' => \QalamForms\Payments\Payments::decimal((int) $submission->amount),
                'currency' => $submission->currency,
                'reference' => $submission->payment_reference,
                'paid_at' => $submission->paid_at?->toIso8601String(),
            ];
        }
        $secret = (string) $form->webhook_secret;

        dispatch(fn () => self::send($url, $secret, $payload))->afterResponse();
    }

    public static function send(string $url, string $secret, array $payload): bool
    {
        $ip = self::address($url);

        if ($ip === null) {
            Log::warning('Form webhook skipped: only public HTTPS addresses are called', ['host' => parse_url($url, PHP_URL_HOST)]);

            return false;
        }

        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: 443);

        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();

        try {
            $response = Http::withHeaders([
                'X-Qalam-Timestamp' => $timestamp,
                'X-Qalam-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
                'User-Agent' => 'Qalam-Forms',
            ])->withOptions(['curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]]])->withBody($body, 'application/json')->connectTimeout(5)->timeout(10)->withoutRedirecting()->post($url);
        } catch (Throwable $e) {
            Log::warning('Form webhook failed', ['host' => parse_url($url, PHP_URL_HOST), 'error' => $e->getMessage()]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('Form webhook refused', ['host' => parse_url($url, PHP_URL_HOST), 'status' => $response->status()]);
        }

        return $response->successful();
    }

    /** HTTPS, no credentials in the URL, and every address the host resolves to is public. */
    public static function allowed(string $url): bool
    {
        return self::address($url) !== null;
    }

    /**
     * The checked address the request is pinned to (CURLOPT_RESOLVE), so the host cannot resolve
     * to another address between the check and the call. Null when the URL may not be called.
     */
    public static function address(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = trim((string) $parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($ips === []) {
            return null;
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }

        return $ips[0];
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $ips = [];

        foreach ([DNS_A, DNS_AAAA] as $type) {
            foreach ((array) @dns_get_record($host, $type) as $record) {
                $ips[] = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
            }
        }

        return array_values(array_filter($ips));
    }
}
