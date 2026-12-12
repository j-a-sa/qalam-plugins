<?php

namespace QalamCaptcha\Providers;

use QalamCaptcha\Captcha;

class RecaptchaV3 extends RecaptchaV2
{
    public function threshold(): float
    {
        $score = (float) $this->setting('recaptcha_score', 0.5);

        return $score > 0 && $score <= 1 ? $score : 0.5;
    }

    protected function accepts(array $answer, string $context): bool
    {
        return is_numeric($answer['score'] ?? null)
            && (float) $answer['score'] >= $this->threshold()
            && ($answer['action'] ?? null) === Captcha::action($context);
    }
}
