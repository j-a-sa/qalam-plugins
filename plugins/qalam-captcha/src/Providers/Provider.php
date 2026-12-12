<?php

namespace QalamCaptcha\Providers;

use Illuminate\Http\Request;
use QalamCaptcha\Captcha;

abstract class Provider
{
    public const PASSED = 'passed';

    public const FAILED = 'failed';

    public const MISSING = 'missing';

    public const UNAVAILABLE = 'unavailable';

    public function __construct(protected readonly Captcha $captcha) {}

    abstract public function configured(): bool;

    abstract public function widgetConfig(string $context): array;

    abstract public function verify(Request $request, string $context): string;

    protected function setting(string $key, mixed $default = null): mixed
    {
        return $this->captcha->plugin()->setting($key, $default);
    }
}
