<?php

namespace QalamNewsletter;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use QalamNewsletter\Models\Click;
use QalamNewsletter\Models\Open;

/**
 * Optional open and click tracking. Links in campaign and automation emails go through a signed
 * redirect (HMAC over the email, the subscriber and the exact URL), and a 1x1 image marks the first
 * open. Only ids and times are stored, never the IP address or the browser.
 */
final class Tracking
{
    public const CAMPAIGN = 'c';

    public const STEP = 's';

    public const MAX_URL = 2000;

    public const GIF = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff\x21\xf9\x04\x01\x00\x00\x00\x00\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00\x3b";

    private const AUTOMATED = '~bot\b|bot/|crawl|spider|slurp|preview|prefetch|curl|wget|python|java/|go-http|okhttp|libwww|headless|phantom|scanner|barracuda|mimecast|proofpoint|safelinks|urldefense|trendmicro|symantec|forcepoint|facebookexternalhit|whatsapp|slackbot|discordbot|telegrambot|linkedinbot|skypeuripreview~i';

    public static function enabled(Plugin $plugin): bool
    {
        return (bool) $plugin->setting('tracking', false);
    }

    public static function sign(string $action, string $kind, int $ref, int $subscriber, string $url = ''): string
    {
        return hash_hmac('sha256', implode('|', ['qalam-newsletter-track', $action, $kind, $ref, $subscriber, $url]), (string) config('app.key'));
    }

    public static function verify(string $signature, string $action, string $kind, int $ref, int $subscriber, string $url = ''): bool
    {
        return in_array($kind, [self::CAMPAIGN, self::STEP], true) && hash_equals(self::sign($action, $kind, $ref, $subscriber, $url), $signature);
    }

    public static function openUrl(string $kind, int $ref, int $subscriber): string
    {
        return url('/qalam-newsletter/o/'.$kind.'/'.$ref.'/'.$subscriber.'/'.self::sign('open', $kind, $ref, $subscriber).'.gif');
    }

    public static function clickUrl(string $kind, int $ref, int $subscriber, string $target): string
    {
        return url('/qalam-newsletter/c/'.$kind.'/'.$ref.'/'.$subscriber.'/'.self::sign('click', $kind, $ref, $subscriber, $target)).'?u='.rawurlencode($target);
    }

    public static function trackable(string $url): bool
    {
        return strlen($url) <= self::MAX_URL && preg_match('~^https?://[^\s/?#]+~i', $url) === 1;
    }

    public static function rewrite(string $html, string $kind, int $ref, int $subscriber): string
    {
        $html = (string) preg_replace_callback('~(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2~is', function (array $m) use ($kind, $ref, $subscriber) {
            $target = trim(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if (! self::trackable($target)) {
                return $m[0];
            }

            return $m[1].$m[2].e(self::clickUrl($kind, $ref, $subscriber, $target)).$m[2];
        }, $html);

        return $html.'<img src="'.e(self::openUrl($kind, $ref, $subscriber)).'" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;margin:0;padding:0">';
    }

    /** HEAD requests, link scanners, preview fetchers and prefetching are not people opening or clicking. */
    public static function automated(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return true;
        }

        foreach (['Purpose', 'Sec-Purpose', 'X-Purpose', 'X-Moz'] as $header) {
            if (preg_match('~prefetch|preview|prerender~i', (string) $request->headers->get($header)) === 1) {
                return true;
            }
        }

        $agent = trim((string) $request->userAgent());

        return $agent === '' || preg_match(self::AUTOMATED, $agent) === 1;
    }

    public static function recordOpen(string $kind, int $ref, int $subscriber): void
    {
        Open::query()->insertOrIgnore(['kind' => $kind, 'ref_id' => $ref, 'subscriber_id' => $subscriber, 'created_at' => now()]);
    }

    public static function recordClick(string $kind, int $ref, int $subscriber, string $url): void
    {
        $hash = hash('sha256', $url);
        $now = now();
        $inserted = Click::query()->insertOrIgnore(['kind' => $kind, 'ref_id' => $ref, 'subscriber_id' => $subscriber, 'url_hash' => $hash, 'url' => $url, 'clicks' => 1, 'created_at' => $now, 'updated_at' => $now]);

        if ($inserted === 0) {
            Click::query()->where(['kind' => $kind, 'ref_id' => $ref, 'subscriber_id' => $subscriber, 'url_hash' => $hash])
                ->update(['clicks' => DB::raw('clicks + 1'), 'updated_at' => $now]);
        }

        self::recordOpen($kind, $ref, $subscriber);
    }

    /** @return array{opens: int, clicks: int, open_rate: ?float, click_rate: ?float} */
    public static function stats(string $kind, int $ref, int $sent): array
    {
        $opens = Open::query()->where('kind', $kind)->where('ref_id', $ref)->count();
        $clicks = Click::query()->where('kind', $kind)->where('ref_id', $ref)->distinct()->count('subscriber_id');

        return [
            'opens' => $opens,
            'clicks' => $clicks,
            'open_rate' => $sent > 0 ? round(min(100, $opens * 100 / $sent), 1) : null,
            'click_rate' => $sent > 0 ? round(min(100, $clicks * 100 / $sent), 1) : null,
        ];
    }

    public static function summary(string $kind, int $ref, int $sent): string
    {
        $stats = self::stats($kind, $ref, $sent);

        if ($stats['open_rate'] === null) {
            return '—';
        }

        return __('qalam-newsletter::messages.rates', ['opens' => $stats['open_rate'], 'clicks' => $stats['click_rate']]);
    }
}
