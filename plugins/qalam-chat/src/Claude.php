<?php

namespace QalamChat;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class Claude
{
    public const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    public function __construct(private string $key, private string $model) {}

    public function reply(string $system, array $messages, int $maxTokens = 700): string
    {
        $response = Http::timeout(45)->withHeaders([
            'x-api-key' => $this->key,
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()->post(self::ENDPOINT, [
            'model' => $this->model,
            'max_tokens' => $maxTokens,
            'system' => $system,
            'messages' => $messages,
        ]);

        if (! $response->ok()) {
            throw new RuntimeException('Anthropic API '.$response->status().': '.mb_substr((string) $response->json('error.message', $response->body()), 0, 200));
        }

        return trim(collect((array) $response->json('content', []))->where('type', 'text')->pluck('text')->implode("\n"));
    }
}
