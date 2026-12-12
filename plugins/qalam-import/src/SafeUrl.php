<?php

namespace QalamImport;

use Closure;
use RuntimeException;

/**
 * Guards downloads of image URLs found in imported content (SSRF): only http(s), and only hosts
 * that resolve exclusively to public addresses. The checked address is pinned for the request
 * and every redirect is checked again, so DNS tricks cannot reach the server's own network.
 */
final class SafeUrl
{
    /** Blocked IPv4 ranges (besides what PHP's private/reserved filters already reject). */
    private const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
    ];

    private static ?Closure $resolver = null;

    /** Replaces DNS resolution (tests). */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * @return array{host: string, port: int, ip: string} the host and the public address to connect to
     *
     * @throws RuntimeException when the URL is not allowed
     */
    public static function check(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException(__('qalam-import::messages.url_blocked'));
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($ips === []) {
            throw new RuntimeException(__('qalam-import::messages.url_unresolved'));
        }

        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                throw new RuntimeException(__('qalam-import::messages.url_blocked'));
            }
        }

        return ['host' => $host, 'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)), 'ip' => $ips[0]];
    }

    public static function allowed(string $url): bool
    {
        try {
            self::check($url);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    public static function isPublic(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            foreach (self::BLOCKED_V4 as $cidr) {
                if (self::inV4($ip, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        $bin = inet_pton($ip);

        if ($bin === false) {
            return false;
        }

        // IPv4-mapped/compatible (::ffff:a.b.c.d, ::a.b.c.d): judge the embedded IPv4 address.
        if (str_starts_with($bin, str_repeat("\0", 10)."\xff\xff") || str_starts_with($bin, str_repeat("\0", 12))) {
            return self::isPublic((string) inet_ntop(substr($bin, 12)));
        }

        $first = ord($bin[0]);
        $second = ord($bin[1]);

        return ! (
            ($first & 0xFE) === 0xFC                      // fc00::/7 unique local
            || ($first === 0xFE && ($second & 0xC0) === 0x80) // fe80::/10 link local
            || ($first === 0xFE && ($second & 0xC0) === 0xC0) // fec0::/10 site local
            || $first === 0xFF                              // multicast
            || str_starts_with($bin, "\x20\x01\x0d\xb8")       // 2001:db8::/32 documentation
            || str_starts_with($bin, "\x00\x64\xff\x9b")       // 64:ff9b::/96 NAT64
            || str_starts_with($bin, "\x20\x02")               // 2002::/16 6to4 (may embed private IPv4)
        );
    }

    private static function inV4(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $mask = $bits === '0' ? 0 : (~0 << (32 - (int) $bits)) & 0xFFFFFFFF;

        return (ip2long($ip) & $mask) === (ip2long($net) & $mask);
    }

    private static function resolve(string $host): array
    {
        if (self::$resolver) {
            return array_values(array_filter((array) (self::$resolver)($host), fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP)));
        }

        $ips = [];

        foreach ([DNS_A => 'ip', DNS_AAAA => 'ipv6'] as $type => $field) {
            $records = @dns_get_record($host, $type);

            foreach (is_array($records) ? $records : [] as $record) {
                if (! empty($record[$field])) {
                    $ips[] = $record[$field];
                }
            }
        }

        if ($ips === []) {
            $ips = @gethostbynamel($host) ?: [];
        }

        return array_values(array_unique($ips));
    }
}
