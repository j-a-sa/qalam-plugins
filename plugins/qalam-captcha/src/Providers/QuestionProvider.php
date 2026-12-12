<?php

namespace QalamCaptcha\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use QalamCaptcha\Art\Painter;

/** A question drawn as an image. The answer travels only as a signed digest that expires and works once. */
abstract class QuestionProvider extends LocalProvider
{
    /** @return array{0: string, 1: string} the text to draw and the expected answer */
    abstract protected function question(): array;

    abstract protected function numeric(): bool;

    public function widgetConfig(string $context): array
    {
        return parent::widgetConfig($context) + ['numeric' => $this->numeric()];
    }

    public function challenge(): array
    {
        [$text, $answer] = $this->question();
        $nonce = bin2hex(random_bytes(16));
        $expires = now()->timestamp + self::TTL;

        return ['id' => $nonce.'.'.$expires.'.'.self::digest($nonce, $expires, $answer), 'image' => Painter::dataUri($text)];
    }

    public function verify(Request $request, string $context): string
    {
        $id = $request->input('qalam_captcha_id');
        $answer = $request->input('qalam_captcha_answer');

        if (! is_string($id) || ! is_string($answer) || trim($answer) === '') {
            return self::MISSING;
        }

        if (! preg_match('/^([a-f0-9]{32})\.(\d{10,})\.([a-f0-9]{64})$/', $id, $m) || (int) $m[2] < now()->timestamp) {
            return self::FAILED;
        }

        if (! Cache::add('qalam-captcha:q:'.$m[1], 1, self::TTL + 60)) {
            return self::FAILED;
        }

        return hash_equals($m[3], self::digest($m[1], (int) $m[2], self::normalize($answer))) ? self::PASSED : self::FAILED;
    }

    /** Arabic-Indic and Persian digits count as digits; case, spaces and dashes are ignored. */
    public static function normalize(string $answer): string
    {
        $answer = \App\Core\Arabic\ArabicText::toLatinDigits($answer);

        return strtoupper((string) preg_replace('/[\s\-_.]+/u', '', mb_substr($answer, 0, 32)));
    }

    private static function digest(string $nonce, int $expires, string $answer): string
    {
        return hash_hmac('sha256', $nonce.'|'.$expires.'|'.$answer, self::key());
    }
}
