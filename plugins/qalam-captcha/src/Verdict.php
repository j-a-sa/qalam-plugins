<?php

namespace QalamCaptcha;

final class Verdict
{
    public const HAM = 'ham';

    public const SPAM = 'spam';

    public const REJECT = 'reject';

    public const HOLD = 'hold';

    /** @param  list<string>  $reasons */
    public function __construct(
        public readonly int $score,
        public readonly int $threshold,
        public readonly array $reasons,
        public readonly string $action = self::REJECT,
    ) {}

    public static function ham(): self
    {
        return new self(0, 1, []);
    }

    public function isSpam(): bool
    {
        return $this->score >= $this->threshold;
    }

    public function status(): string
    {
        return $this->isSpam() ? self::SPAM : self::HAM;
    }

    /** @return list<string> */
    public function labels(): array
    {
        return array_map(fn (string $reason) => self::label($reason), $this->reasons);
    }

    public static function label(string $reason): string
    {
        $key = 'qalam-captcha::messages.reason_'.$reason;
        $label = __($key);

        return $label === $key ? $reason : (string) $label;
    }

    /** @return array{status: string, spam: bool, action: ?string, score: int, reasons: list<string>, labels: list<string>, message: ?string} */
    public function toArray(): array
    {
        $spam = $this->isSpam();

        return [
            'status' => $this->status(),
            'spam' => $spam,
            'action' => $spam ? $this->action : null,
            'score' => $this->score,
            'reasons' => $this->reasons,
            'labels' => $this->labels(),
            'message' => $spam && $this->action === self::REJECT ? (string) __('qalam-captcha::messages.spam_rejected') : null,
        ];
    }
}
