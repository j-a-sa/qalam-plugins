<?php

namespace QalamNotify\Channels;

final class Result
{
    public function __construct(public readonly bool $ok, public readonly ?string $error = null) {}

    public static function ok(): self
    {
        return new self(true);
    }

    public static function fail(string $error): self
    {
        return new self(false, mb_substr($error, 0, 500));
    }
}
