<?php

namespace QalamCaptcha\Providers;

class ImageCode extends QuestionProvider
{
    public const DIGITS = '23456789';

    public const LETTERS = 'ACEFHJKLMNPRTUVWXY2345679';

    protected function numeric(): bool
    {
        return $this->setting('image_charset', 'digits') !== 'letters';
    }

    public function length(): int
    {
        return max(4, min(7, (int) $this->setting('image_length', 5)));
    }

    protected function question(): array
    {
        $chars = $this->numeric() ? self::DIGITS : self::LETTERS;
        $code = '';

        for ($i = 0; $i < $this->length(); $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return [$code, $code];
    }
}
