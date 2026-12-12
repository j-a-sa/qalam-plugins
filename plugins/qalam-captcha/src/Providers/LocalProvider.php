<?php

namespace QalamCaptcha\Providers;

abstract class LocalProvider extends Provider
{
    public const TTL = 600;

    abstract public function challenge(): array;

    public function configured(): bool
    {
        return true;
    }

    public function widgetConfig(string $context): array
    {
        return ['challenge' => route('qalam-captcha.challenge', [], false)];
    }

    protected static function key(): string
    {
        return hash_hmac('sha256', 'qalam-captcha', (string) config('app.key'));
    }
}
