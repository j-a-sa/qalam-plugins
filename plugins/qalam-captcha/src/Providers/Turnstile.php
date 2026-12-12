<?php

namespace QalamCaptcha\Providers;

use QalamCaptcha\Captcha;

class Turnstile extends RemoteProvider
{
    protected function prefix(): string
    {
        return 'turnstile';
    }

    protected function endpoint(): string
    {
        return 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    }

    protected function field(): string
    {
        return 'cf-turnstile-response';
    }

    protected function accepts(array $answer, string $context): bool
    {
        return ! isset($answer['action']) || $answer['action'] === '' || $answer['action'] === Captcha::action($context);
    }
}
