<?php

namespace QalamCaptcha\Providers;

class RecaptchaV2 extends RemoteProvider
{
    protected function prefix(): string
    {
        return 'recaptcha';
    }

    protected function endpoint(): string
    {
        return 'https://www.google.com/recaptcha/api/siteverify';
    }

    protected function field(): string
    {
        return 'g-recaptcha-response';
    }

    protected function accepts(array $answer, string $context): bool
    {
        return ! isset($answer['score']);
    }
}
