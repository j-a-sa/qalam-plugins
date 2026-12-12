<?php

namespace QalamCaptcha\Providers;

class HCaptcha extends RemoteProvider
{
    protected function prefix(): string
    {
        return 'hcaptcha';
    }

    protected function endpoint(): string
    {
        return 'https://api.hcaptcha.com/siteverify';
    }

    protected function field(): string
    {
        return 'h-captcha-response';
    }

    protected function accepts(array $answer, string $context): bool
    {
        return true;
    }

    protected function payload(string $secret, string $token, string $ip): array
    {
        return parent::payload($secret, $token, $ip) + ['sitekey' => $this->siteKey()];
    }
}
