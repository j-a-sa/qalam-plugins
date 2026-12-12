<?php

namespace QalamAiAssistant;

use App\Plugins\PluginManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use QalamAiAssistant\Agent\ToolError;
use RuntimeException;

final class Ai
{
    public const DAILY_CALLS = 200;

    public static function plugin(): Plugin
    {
        return app(PluginManager::class)->instance('qalam-ai-assistant');
    }

    public static function configured(): bool
    {
        return self::key() !== '';
    }

    public static function key(): string
    {
        return \App\Core\Ai\Connection::key();
    }

    public static function ask(string $system, array|string $content, int $maxTokens = 2000): string
    {
        $reply = self::call([
            'max_tokens' => $maxTokens,
            'system' => $system.self::voice(),
            'messages' => [['role' => 'user', 'content' => $content]],
        ]);

        return trim(collect((array) ($reply['content'] ?? []))->where('type', 'text')->pluck('text')->implode("\n"));
    }

    public static function voice(): string
    {
        $voice = trim((string) self::plugin()->setting('voice', ''));

        return $voice !== '' ? "\n\nWriting voice for Arabic text: ".$voice : '';
    }

    /** One Messages API request with the site's key and the plugin's model; returns the decoded response. */
    public static function call(array $body, int $timeout = 120): array
    {
        $key = self::key();

        if ($key === '') {
            throw new RuntimeException(__('qalam-ai-assistant::messages.no_key'));
        }

        self::reserve();

        $response = Http::timeout($timeout)->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->acceptJson()
            ->post('https://api.anthropic.com/v1/messages', ['model' => trim((string) self::plugin()->setting('model', 'claude-sonnet-5-5')) ?: 'claude-sonnet-5-5'] + $body);

        if (! $response->ok()) {
            throw new RuntimeException('Anthropic API '.$response->status().': '.mb_substr((string) $response->json('error.message', $response->body()), 0, 300));
        }

        return (array) $response->json();
    }

    /**
     * Counts one API request against the signed-in user's daily budget (the "daily_calls" setting,
     * 0 = unlimited). The count is atomic, so parallel requests cannot go past it.
     */
    private static function reserve(): void
    {
        $user = auth()->id();
        $limit = max(0, (int) (self::plugin()->setting('daily_calls', self::DAILY_CALLS) ?? self::DAILY_CALLS));

        if ($user === null || $limit === 0) {
            return;
        }

        $key = 'qalam-ai-assistant:calls:'.now()->format('Ymd').':'.$user;
        Cache::add($key, 0, now()->addDay());

        if ((int) Cache::increment($key) > $limit) {
            Cache::decrement($key);

            throw new ToolError(__('qalam-ai-assistant::messages.daily_limit', ['count' => $limit]));
        }
    }

    public static function json(string $system, array|string $content, int $maxTokens = 2000): array
    {
        return self::parse(self::ask($system."\n\nRespond with a single JSON object only, no code fences or commentary.", $content, $maxTokens))
            ?? throw new RuntimeException(__('qalam-ai-assistant::messages.bad_reply'));
    }

    /** The JSON object in a model reply, with or without a code fence around it; null when there is none. */
    public static function parse(string $text): ?array
    {
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text)) ?? $text;
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = $start !== false && $end !== false ? json_decode(substr($text, $start, $end - $start + 1), true) : null;

        return is_array($data) ? $data : null;
    }

    /** Input plus output tokens the API reported for one reply. */
    public static function tokens(array $reply): int
    {
        return max(0, (int) ($reply['usage']['input_tokens'] ?? 0)) + max(0, (int) ($reply['usage']['output_tokens'] ?? 0));
    }

    public static function html(string $text): string
    {
        $text = preg_replace('/^```(?:html)?\s*|\s*```$/', '', trim($text)) ?? $text;

        $text = strip_tags($text, '<p><h2><h3><h4><ul><ol><li><strong><em><b><i><a><blockquote><br><table><thead><tbody><tr><th><td>');

        return trim(preg_replace_callback('/<(\/?)([a-z][a-z0-9]*)\b([^>]*)>/i', function (array $m): string {
            $tag = strtolower($m[2]);

            if ($m[1] !== '' || $tag !== 'a') {
                return '<'.$m[1].$tag.'>';
            }

            $href = preg_match('/\bhref\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $m[3], $h) ? html_entity_decode(($h[2] ?? '').($h[3] ?? '').($h[4] ?? ''), ENT_QUOTES | ENT_HTML5) : '';
            $href = trim($href);

            return preg_match('#^(https?://|mailto:|/(?!/)|\#)#i', $href) && ! preg_match('/[\s\\\\\x00-\x1F\x7F]/u', $href) ? '<a href="'.e($href).'">' : '<a>';
        }, $text) ?? '');
    }
}
