<?php

namespace QalamNewsletter;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\SyncJob;
use RuntimeException;
use Throwable;

/**
 * Pushes subscriber changes to Mailchimp and to an optional signed webhook through an outbox table
 * that the scheduler works through every minute, retrying failures with growing waits. Mailchimp
 * always gets the subscriber's current state, so a late or repeated push is harmless.
 */
class Sync
{
    public const MAILCHIMP = 'mailchimp';

    private const BLOCKED = ['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '64:ff9b::/96', '64:ff9b:1::/48', '2002::/16', '2001::/32'];

    public const WEBHOOK = 'webhook';

    public const CONFIRMED = 'subscriber.confirmed';

    public const UNSUBSCRIBED = 'subscriber.unsubscribed';

    public const TAG_ADDED = 'subscriber.tag_added';

    public const TAG_REMOVED = 'subscriber.tag_removed';

    public const SYNC = 'subscriber.sync';

    public const BACKOFF = [1, 5, 15, 60, 240];

    public const MAX_ATTEMPTS = 6;

    public const BATCH = 20;

    public function __construct(private Plugin $plugin) {}

    public function mailchimpReady(): bool
    {
        return $this->mailchimpBase() !== null && $this->audience() !== null;
    }

    public function webhookReady(): bool
    {
        return $this->webhookUrl() !== '' && $this->webhookSecret() !== '';
    }

    public function queue(Subscriber $subscriber, string $event, ?string $tag = null): void
    {
        if ($this->mailchimpReady() && in_array($subscriber->status, [Subscriber::ACTIVE, Subscriber::UNSUBSCRIBED], true)) {
            $this->queueMailchimp($subscriber, $event === self::TAG_REMOVED ? $tag : null);
        }

        if ($this->webhookReady() && $event !== self::SYNC) {
            SyncJob::query()->create([
                'target' => self::WEBHOOK,
                'subscriber_id' => $subscriber->id,
                'event' => $event,
                'payload' => $this->webhookPayload($subscriber, $event, $tag),
                'available_at' => now(),
            ]);
        }
    }

    public function queueAll(): int
    {
        if (! $this->mailchimpReady()) {
            return 0;
        }

        $count = 0;
        Subscriber::query()->whereIn('status', [Subscriber::ACTIVE, Subscriber::UNSUBSCRIBED])->orderBy('id')
            ->chunkById(500, function ($subscribers) use (&$count) {
                foreach ($subscribers as $subscriber) {
                    $this->queueMailchimp($subscriber, null);
                    $count++;
                }
            });

        return $count;
    }

    public function run(int $limit = self::BATCH): int
    {
        $done = 0;
        $jobs = SyncJob::query()->whereNull('failed_at')->where('available_at', '<=', now())->orderBy('id')->limit($limit)->get();

        foreach ($jobs as $job) {
            try {
                $job->target === self::MAILCHIMP ? $this->pushMailchimp($job) : $this->pushWebhook($job);
                $job->delete();
                $done++;
            } catch (Throwable $e) {
                $this->retry($job, $e);
            }
        }

        return $done;
    }

    /** @return array{ok: bool, message: string} */
    public function testConnection(): array
    {
        if (! $this->mailchimpReady()) {
            return ['ok' => false, 'message' => __('qalam-newsletter::messages.mailchimp_missing')];
        }

        try {
            $response = $this->client()->get('lists/'.$this->audience(), ['fields' => 'id,name,stats.member_count']);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'message' => $this->problem($response)];
        }

        return ['ok' => true, 'message' => __('qalam-newsletter::messages.mailchimp_ok', ['name' => (string) $response->json('name'), 'count' => (int) $response->json('stats.member_count')])];
    }

    public static function memberHash(string $email): string
    {
        return md5(mb_strtolower(trim($email)));
    }

    public static function sign(string $timestamp, string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /** HTTPS, no credentials in the URL, and every address the host resolves to is public. */
    public static function allowed(string $url): bool
    {
        return self::address($url) !== null;
    }

    /** The public address the webhook host resolves to, checked once and then used for the connection, or null. */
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
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false || IpUtils::checkIp($ip, self::BLOCKED)) {
                return null;
            }
        }

        return $ips[0];
    }

    private function queueMailchimp(Subscriber $subscriber, ?string $removedTag): void
    {
        $pending = SyncJob::query()->where('target', self::MAILCHIMP)->where('subscriber_id', $subscriber->id)->whereNull('failed_at')->where('attempts', 0)->first();

        if ($pending) {
            if ($removedTag !== null && $removedTag !== '') {
                $payload = (array) $pending->payload;
                $payload['removed'] = array_values(array_unique([...(array) ($payload['removed'] ?? []), $removedTag]));
                $pending->forceFill(['payload' => $payload])->save();
            }

            return;
        }

        SyncJob::query()->create([
            'target' => self::MAILCHIMP,
            'subscriber_id' => $subscriber->id,
            'event' => self::SYNC,
            'payload' => ['removed' => $removedTag !== null && $removedTag !== '' ? [$removedTag] : []],
            'available_at' => now(),
        ]);
    }

    private function pushMailchimp(SyncJob $job): void
    {
        if (! $this->mailchimpReady()) {
            throw new PermanentFailure(__('qalam-newsletter::messages.mailchimp_missing'));
        }

        $subscriber = Subscriber::query()->with('tags')->find($job->subscriber_id);

        if (! $subscriber || ! in_array($subscriber->status, [Subscriber::ACTIVE, Subscriber::UNSUBSCRIBED], true)) {
            return;
        }

        $hash = self::memberHash($subscriber->email);
        $status = $subscriber->status === Subscriber::ACTIVE ? 'subscribed' : 'unsubscribed';
        $member = array_filter([
            'email_address' => $subscriber->email,
            'status_if_new' => $status,
            'status' => $status,
            'language' => $subscriber->locale ?: null,
            'merge_fields' => filled($subscriber->name) ? ['FNAME' => (string) $subscriber->name] : null,
        ], fn ($value) => $value !== null);

        $this->check($this->client()->put('lists/'.$this->audience().'/members/'.$hash, $member));

        $current = $subscriber->tags->pluck('name')->map(fn ($name) => (string) $name)->all();
        $removed = array_diff(array_map('strval', (array) (($job->payload ?? [])['removed'] ?? [])), $current);
        $tags = [
            ...array_map(fn (string $name) => ['name' => $name, 'status' => 'active'], $current),
            ...array_map(fn (string $name) => ['name' => $name, 'status' => 'inactive'], array_values($removed)),
        ];

        if ($tags !== []) {
            $this->check($this->client()->post('lists/'.$this->audience().'/members/'.$hash.'/tags', ['tags' => $tags]));
        }
    }

    private function pushWebhook(SyncJob $job): void
    {
        $url = $this->webhookUrl();

        if (! $this->webhookReady()) {
            throw new PermanentFailure(__('qalam-newsletter::messages.webhook_missing'));
        }

        $ip = self::address($url);

        if ($ip === null) {
            throw new PermanentFailure('Only public HTTPS webhook addresses are called');
        }

        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: 443);

        $body = (string) json_encode((array) $job->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();

        $this->check(Http::withHeaders([
            'X-Qalam-Timestamp' => $timestamp,
            'X-Qalam-Signature' => self::sign($timestamp, $body, $this->webhookSecret()),
            'X-Qalam-Event' => $job->event,
            'User-Agent' => 'Qalam-Newsletter',
        ])->withOptions(['curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]]])->withBody($body, 'application/json')->connectTimeout(5)->timeout(10)->withoutRedirecting()->post($url));
    }

    private function webhookPayload(Subscriber $subscriber, string $event, ?string $tag): array
    {
        return array_filter([
            'event' => $event,
            'occurred_at' => now()->toIso8601String(),
            'subscriber' => [
                'email' => $subscriber->email,
                'name' => $subscriber->name,
                'locale' => $subscriber->locale,
                'status' => $subscriber->status,
                'tags' => $subscriber->tags()->orderBy('name')->pluck('name')->all(),
            ],
            'tag' => $tag,
        ], fn ($value) => $value !== null);
    }

    private function retry(SyncJob $job, Throwable $e): void
    {
        $attempts = $job->attempts + 1;
        $permanent = $e instanceof PermanentFailure || $attempts >= self::MAX_ATTEMPTS;

        $job->forceFill([
            'attempts' => $attempts,
            'last_error' => mb_substr($e->getMessage(), 0, 255),
            'available_at' => now()->addMinutes(self::BACKOFF[min($attempts, count(self::BACKOFF)) - 1]),
            'failed_at' => $permanent ? now() : null,
        ])->save();

        Log::warning('Newsletter sync failed', ['target' => $job->target, 'attempts' => $attempts, 'final' => $permanent, 'error' => mb_substr($e->getMessage(), 0, 255)]);
    }

    private function check(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $message = $this->problem($response);

        if ($response->clientError() && $response->status() !== 429) {
            throw new PermanentFailure($message);
        }

        throw new RuntimeException($message);
    }

    private function problem(Response $response): string
    {
        $detail = $response->json('detail') ?? $response->json('title');

        return 'HTTP '.$response->status().(is_string($detail) && $detail !== '' ? ': '.mb_substr($detail, 0, 200) : '');
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl((string) $this->mailchimpBase())
            ->withBasicAuth('qalam', $this->apiKey())
            ->acceptJson()->asJson()
            ->withHeaders(['User-Agent' => 'Qalam-Newsletter'])
            ->connectTimeout(5)->timeout(15)->withoutRedirecting();
    }

    private function apiKey(): string
    {
        return trim((string) $this->plugin->setting('mailchimp_api_key', ''));
    }

    private function mailchimpBase(): ?string
    {
        $key = $this->apiKey();

        if (! preg_match('/^[0-9a-f]{32}-([a-z]{2,4}[0-9]{1,3})$/i', $key, $m)) {
            return null;
        }

        return 'https://'.strtolower($m[1]).'.api.mailchimp.com/3.0/';
    }

    private function audience(): ?string
    {
        $id = trim((string) $this->plugin->setting('mailchimp_audience', ''));

        return preg_match('/^[A-Za-z0-9]{1,32}$/', $id) ? $id : null;
    }

    private function webhookUrl(): string
    {
        return trim((string) $this->plugin->setting('webhook_url', ''));
    }

    private function webhookSecret(): string
    {
        return trim((string) $this->plugin->setting('webhook_secret', ''));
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
