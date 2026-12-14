<?php

namespace QalamPush;

use App\Models\Post;
use App\Plugins\PluginManager;
use App\Support\Locales;
use App\Themes\ViewData;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use QalamPush\Models\Message;
use QalamPush\Models\Subscription;
use Throwable;

class Sender
{
    public const BATCH = 50;

    public const MAX_FAILURES = 5;

    public static function queue(string $title, ?string $body, ?string $url, ?string $locale = null, ?int $postId = null): ?Message
    {
        if ($postId !== null && Message::query()->where('post_id', $postId)->exists()) {
            return null;
        }

        $message = Message::query()->create([
            'title' => Str::limit(trim($title), 115, '…'),
            'body' => $body !== null && trim($body) !== '' ? Str::limit(trim($body), 290, '…') : null,
            'url' => $url,
            'locale' => $locale,
            'post_id' => $postId,
            'status' => 'queued',
        ]);

        \Illuminate\Support\defer(fn () => self::run());

        return $message;
    }

    public static function forPost(Post $post): ?Message
    {
        $plugin = app(PluginManager::class)->instance('qalam-push');

        if (! $plugin || ! $plugin->setting('auto_posts', true) || $post->type !== Post::TYPE_POST || $post->status !== Post::PUBLISHED) {
            return null;
        }

        $excerpt = (string) ($post->excerpt ?? '') ?: Str::limit(qalam_plain_text((string) $post->content_html), 160);

        return self::queue((string) $post->title, $excerpt, ViewData::postUrl($post), count(Locales::enabled()) > 1 ? $post->locale : null, $post->id);
    }

    public static function run(): int
    {
        $done = 0;

        while ($message = Message::query()->where('status', 'queued')->orderBy('id')->first()) {
            if (Message::query()->whereKey($message->id)->where('status', 'queued')->update(['status' => 'sending']) !== 1) {
                continue;
            }

            self::send($message->fresh());
            $done++;
        }

        return $done;
    }

    public static function send(Message $message): void
    {
        Vapid::ensure();
        $plugin = app(PluginManager::class)->instance('qalam-push');
        $payload = json_encode(array_filter([
            'title' => $message->title,
            'body' => $message->body,
            'url' => $message->url ?: url('/'),
            'icon' => self::icon(),
            'tag' => 'qalam-push-'.$message->id,
            'lang' => $message->locale,
            'dir' => $message->locale ? Locales::dir($message->locale) : null,
        ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ttl = max(0, min(2419200, (int) ($plugin?->setting('ttl_hours', 24) ?? 24) * 3600));
        $subject = self::subject($plugin?->setting('contact'));
        $sent = 0;
        $failed = 0;
        $headers = [];

        Subscription::query()->when($message->locale, fn ($q) => $q->where(fn ($q) => $q->where('locale', $message->locale)->orWhereNull('locale')))
            ->chunkById(self::BATCH, function ($subscriptions) use ($payload, $ttl, $subject, &$sent, &$failed, &$headers) {
                $bodies = [];

                foreach ($subscriptions as $subscription) {
                    try {
                        $bodies[$subscription->id] = Encryption::encrypt((string) $payload, $subscription->p256dh, $subscription->auth);
                        $origin = (string) parse_url($subscription->endpoint, PHP_URL_HOST);
                        $headers[$origin] ??= Vapid::header($subscription->endpoint, $subject);
                    } catch (Throwable) {
                        $subscription->delete();
                        $failed++;
                    }
                }

                $responses = Http::pool(fn (Pool $pool) => $subscriptions->filter(fn ($s) => isset($bodies[$s->id]))->map(fn (Subscription $s) => $pool->as((string) $s->id)
                    ->withHeaders(['Authorization' => $headers[(string) parse_url($s->endpoint, PHP_URL_HOST)], 'Content-Encoding' => 'aes128gcm', 'TTL' => (string) $ttl, 'Urgency' => 'normal'])
                    ->withBody($bodies[$s->id], 'application/octet-stream')->timeout(10)->connectTimeout(5)->withoutRedirecting()
                    ->post($s->endpoint))->values()->all());

                foreach ($subscriptions as $subscription) {
                    $response = $responses[(string) $subscription->id] ?? null;

                    if ($response === null && ! isset($bodies[$subscription->id])) {
                        continue;
                    }

                    if ($response instanceof Response && $response->successful()) {
                        $sent++;
                        $subscription->failures > 0 && $subscription->update(['failures' => 0]);

                        continue;
                    }

                    $failed++;

                    if ($response instanceof Response && in_array($response->status(), [403, 404, 410], true) || $subscription->failures + 1 >= self::MAX_FAILURES) {
                        $subscription->delete();
                    } else {
                        $subscription->increment('failures');
                    }
                }
            });

        $message->update(['status' => 'sent', 'sent_count' => $sent, 'failed_count' => $failed, 'sent_at' => now()]);
    }

    public static function subject(mixed $contact): string
    {
        foreach ([$contact, config('mail.from.address')] as $email) {
            if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) && ! str_ends_with(strtolower($email), '@example.com')) {
                return 'mailto:'.$email;
            }
        }

        $site = url('/');

        return str_starts_with($site, 'https://') ? $site : 'mailto:push@'.(parse_url($site, PHP_URL_HOST) ?: 'localhost');
    }

    private static function icon(): ?string
    {
        $icon = app(\App\Core\Settings\Settings::class)->get('general.favicon');

        return is_string($icon) && $icon !== '' ? Storage::disk('uploads')->url($icon) : null;
    }
}
