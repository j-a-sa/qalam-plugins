<?php

namespace QalamNotify\Channels;

use Illuminate\Support\Facades\Http;
use QalamNotify\Config;
use Throwable;

final class WhatsApp
{
    public const API = 'https://graph.facebook.com/v21.0/';

    public static function configured(?array $config = null): bool
    {
        $c = $config ?? Config::get();

        return filled($c['whatsapp_phone_id']) && filled($c['whatsapp_token']);
    }

    public static function send(string $to, ?string $template, ?string $language, array $params, string $text): Result
    {
        $c = Config::get();

        if (! self::configured($c)) {
            return Result::fail(__('qalam-notify::messages.whatsapp_not_configured'));
        }

        $payload = ['messaging_product' => 'whatsapp', 'to' => $to];

        if (filled($template)) {
            $payload['type'] = 'template';
            $payload['template'] = ['name' => $template, 'language' => ['code' => $language ?: 'ar']];

            if ($params !== []) {
                $payload['template']['components'] = [[
                    'type' => 'body',
                    'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => mb_substr((string) $p, 0, 1000) ?: '-'], array_values($params)),
                ]];
            }
        } else {
            $payload['type'] = 'text';
            $payload['text'] = ['preview_url' => true, 'body' => mb_substr($text, 0, 4096)];
        }

        try {
            $response = Http::timeout(15)->acceptJson()->withToken($c['whatsapp_token'])
                ->post(self::API.rawurlencode($c['whatsapp_phone_id']).'/messages', $payload);

            if ($response->successful() && filled($response->json('messages.0.id'))) {
                return Result::ok();
            }

            return Result::fail('HTTP '.$response->status().': '.($response->json('error.message') ?? mb_substr($response->body(), 0, 300)));
        } catch (Throwable $e) {
            return Result::fail($e->getMessage());
        }
    }
}
