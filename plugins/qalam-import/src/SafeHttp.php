<?php

namespace QalamImport;

use Closure;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * GET requests to addresses that come from imported content or from the import form (SSRF):
 * every hop is checked with SafeUrl, redirects are followed by hand (at most 3) and each
 * connection is pinned to the address that was checked. The body is capped while it is
 * being received, so an oversized response is cut off instead of buffered whole.
 */
final class SafeHttp
{
    public const MAX_REDIRECTS = 3;

    /**
     * @param  array{timeout?: int, json?: bool, max_bytes?: int, too_large?: string}  $options
     */
    public static function get(string $url, array $query = [], array $options = []): Response
    {
        // The address pinning below is a cURL option. Without cURL, Guzzle falls back to PHP
        // streams, which would resolve the host again after the check: refuse instead.
        if (! function_exists('curl_exec') || ! function_exists('curl_multi_exec')) {
            throw new RuntimeException(__('qalam-import::messages.curl_required'));
        }

        $max = max(1, (int) ($options['max_bytes'] ?? 20 * 1024 * 1024));
        $tooLarge = (string) ($options['too_large'] ?? __('qalam-import::messages.response_too_large'));

        if ($query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($query);
        }

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $target = SafeUrl::check($url);
            $ip = str_contains($target['ip'], ':') ? '['.$target['ip'].']' : $target['ip'];
            $exceeded = false;

            $request = Http::timeout((int) ($options['timeout'] ?? 30))->withUserAgent('QalamImport/1.0')
                ->withOptions([
                    'stream' => false,
                    'allow_redirects' => false,
                    // Reject a declared oversize body before reading it.
                    'on_headers' => function ($response) use ($max, $tooLarge) {
                        if ((int) $response->getHeaderLine('Content-Length') > $max) {
                            throw new RuntimeException($tooLarge);
                        }
                    },
                    'curl' => [
                        CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$ip],
                        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                        // Abort the transfer as soon as more than $max bytes arrived.
                        CURLOPT_NOPROGRESS => false,
                        CURLOPT_XFERINFOFUNCTION => self::progressGuard($max, $exceeded),
                    ],
                ]);

            if (! empty($options['json'])) {
                $request = $request->acceptJson();
            }

            try {
                $response = $request->get($url);
            } catch (ConnectionException|TransferException $e) {
                if ($exceeded || $e->getPrevious() instanceof RuntimeException || str_contains($e->getMessage(), $tooLarge)) {
                    throw new RuntimeException($tooLarge);
                }

                throw $e;
            }

            // Fallbacks for transports that ignore the curl options (and for fakes in tests).
            if ((int) $response->header('Content-Length') > $max || strlen($response->body()) > $max) {
                throw new RuntimeException($tooLarge);
            }

            $location = trim((string) $response->header('Location'));

            if (! $response->redirect() || $location === '') {
                return $response;
            }

            $url = self::absolute($location, $url);
        }

        throw new RuntimeException(__('qalam-import::messages.too_many_redirects'));
    }

    /** A curl transfer-info callback that aborts (returns 1) once more than $max bytes were received. */
    public static function progressGuard(int $max, bool &$exceeded = false): Closure
    {
        return function ($handle, $downloadTotal, $downloaded) use ($max, &$exceeded): int {
            if ($downloadTotal > $max || $downloaded > $max) {
                $exceeded = true;

                return 1;
            }

            return 0;
        };
    }

    public static function absolute(string $location, string $base): string
    {
        if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $location)) {
            return $location;
        }

        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return ($parts['scheme'] ?? 'http').':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $dir = rtrim(str_replace('\\', '/', dirname((string) ($parts['path'] ?? '/'))), '/');

        return $origin.$dir.'/'.$location;
    }
}
