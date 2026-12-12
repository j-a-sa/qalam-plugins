<?php

namespace QalamCaptcha\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

abstract class RemoteProvider extends Provider
{
    abstract protected function prefix(): string;

    abstract protected function endpoint(): string;

    abstract protected function field(): string;

    abstract protected function accepts(array $answer, string $context): bool;

    public function siteKey(): string
    {
        return trim((string) $this->setting($this->prefix().'_site_key', ''));
    }

    public function configured(): bool
    {
        return $this->siteKey() !== '' && $this->captcha->secret($this->prefix().'_secret') !== '';
    }

    public function widgetConfig(string $context): array
    {
        return ['sitekey' => $this->siteKey()];
    }

    public function verify(Request $request, string $context): string
    {
        $token = $request->input($this->field());

        if (! is_string($token) || trim($token) === '' || strlen($token) > 4096) {
            return self::MISSING;
        }

        $secret = $this->captcha->secret($this->prefix().'_secret');

        if ($secret === null || $secret === '') {
            return self::UNAVAILABLE;
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(8)->post($this->endpoint(), $this->payload($secret, trim($token), (string) $request->ip()));
        } catch (Throwable) {
            return self::UNAVAILABLE;
        }

        $answer = $response->json();

        if (! $response->successful() || ! is_array($answer)) {
            return self::UNAVAILABLE;
        }

        return ($answer['success'] ?? false) === true && $this->accepts($answer, $context) ? self::PASSED : self::FAILED;
    }

    protected function payload(string $secret, string $token, string $ip): array
    {
        return array_filter(['secret' => $secret, 'response' => $token, 'remoteip' => $ip], fn ($v) => $v !== '');
    }
}
