<?php

namespace QalamCaptcha\Providers;

class MathQuestion extends QuestionProvider
{
    protected function numeric(): bool
    {
        return true;
    }

    protected function question(): array
    {
        $ops = $this->setting('math_level', 'easy') === 'hard' ? ['+', '-', '×'] : ['+', '-'];
        $op = $ops[random_int(0, count($ops) - 1)];

        [$a, $b, $result] = match ($op) {
            '×' => [$x = random_int(2, 9), $y = random_int(2, 9), $x * $y],
            '-' => [$x = random_int(6, 19), $y = random_int(1, $x - 1), $x - $y],
            default => [$x = random_int(2, 15), $y = random_int(1, 9), $x + $y],
        };

        return [$a.$op.$b.'=?', (string) $result];
    }
}
