<?php

namespace QalamNotify\Channels;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use QalamNotify\Config;
use Throwable;

final class Sms
{
    public const PROVIDERS = ['unifonic', 'taqnyat', 'msegat', 'twilio'];

    public static function configured(?array $config = null): bool
    {
        $c = $config ?? Config::get();

        return match ($c['sms_provider']) {
            'unifonic' => filled($c['unifonic_app_sid']) && filled($c['sms_sender']),
            'taqnyat' => filled($c['taqnyat_token']) && filled($c['sms_sender']),
            'msegat' => filled($c['msegat_username']) && filled($c['msegat_api_key']) && filled($c['sms_sender']),
            'twilio' => filled($c['twilio_sid']) && filled($c['twilio_token']) && filled($c['twilio_from']),
            default => false,
        };
    }

    public static function send(string $to, string $body): Result
    {
        $c = Config::get();

        if (! self::configured($c)) {
            return Result::fail(__('qalam-notify::messages.sms_not_configured'));
        }

        try {
            $http = Http::timeout(15)->acceptJson();

            return match ($c['sms_provider']) {
                'unifonic' => self::check($http->asForm()->post('https://el.cloud.unifonic.com/rest/SMS/messages', [
                    'AppSid' => $c['unifonic_app_sid'],
                    'SenderID' => $c['sms_sender'],
                    'Body' => $body,
                    'Recipient' => $to,
                ]), fn (array $j) => ($j['success'] ?? null) === true || ($j['success'] ?? null) === 'true'),
                'taqnyat' => self::check($http->withToken($c['taqnyat_token'])->post('https://api.taqnyat.sa/v1/messages', [
                    'recipients' => [$to],
                    'body' => $body,
                    'sender' => $c['sms_sender'],
                ]), fn (array $j) => in_array((int) ($j['statusCode'] ?? 201), [200, 201], true)),
                'msegat' => self::check($http->post('https://www.msegat.com/gw/sendsms.php', [
                    'userName' => $c['msegat_username'],
                    'numbers' => $to,
                    'userSender' => $c['sms_sender'],
                    'apiKey' => $c['msegat_api_key'],
                    'msg' => $body,
                ]), fn (array $j) => in_array((string) ($j['code'] ?? ''), ['1', 'M0000'], true)),
                'twilio' => self::check($http->withBasicAuth($c['twilio_sid'], $c['twilio_token'])->asForm()->post('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($c['twilio_sid']).'/Messages.json', [
                    'To' => '+'.$to,
                    'From' => $c['twilio_from'],
                    'Body' => $body,
                ]), fn (array $j) => filled($j['sid'] ?? null)),
            };
        } catch (Throwable $e) {
            return Result::fail($e->getMessage());
        }
    }

    private static function check(Response $response, callable $accepted): Result
    {
        $json = (array) ($response->json() ?? []);

        if ($response->successful() && $accepted($json)) {
            return Result::ok();
        }

        $message = $json['message'] ?? $json['Message'] ?? $json['errorMessage'] ?? $json['error'] ?? null;

        return Result::fail('HTTP '.$response->status().': '.(is_string($message) ? $message : mb_substr($response->body(), 0, 300)));
    }
}
