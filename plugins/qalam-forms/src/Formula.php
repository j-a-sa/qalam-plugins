<?php

namespace QalamForms;

/**
 * Calculated fields: a formula of numbers, field names in braces, + - * / and parentheses, such as
 * "{quantity} * {price} + 25". It is parsed into tokens and evaluated with a small stack machine,
 * never with eval(). The browser shows the result as the visitor types; the server works it out
 * again from the submitted answers and stores that value, so a changed number in the page is ignored.
 */
final class Formula
{
    public const MAX_LENGTH = 300;

    private const PRECEDENCE = ['+' => 1, '-' => 1, '*' => 2, '/' => 2, 'neg' => 3];

    /** @return list<array{0: string, 1: string|float}>|null tokens as [kind, value], or null when the text is not a formula */
    public static function tokens(string $formula): ?array
    {
        if ($formula === '' || mb_strlen($formula) > self::MAX_LENGTH) {
            return null;
        }

        preg_match_all('/\s*(?:(\d+(?:\.\d+)?)|\{([A-Za-z0-9_\-]{1,60})\}|([+\-*\/()]))/A', $formula, $matches, PREG_SET_ORDER);
        $consumed = implode('', array_map(fn (array $m) => $m[0], $matches));

        if (trim($consumed) === '' || strlen(rtrim($consumed)) !== strlen(rtrim($formula))) {
            return null;
        }

        $tokens = [];

        foreach ($matches as $m) {
            if (($m[1] ?? '') !== '') {
                $tokens[] = ['num', (float) $m[1]];
            } elseif (($m[2] ?? '') !== '') {
                $tokens[] = ['ref', $m[2]];
            } else {
                $tokens[] = ['op', $m[3]];
            }
        }

        return self::rpn($tokens) === null ? null : $tokens;
    }

    /** @return list<string> the field names a formula uses */
    public static function references(string $formula): array
    {
        $refs = [];

        foreach (self::tokens($formula) ?? [] as [$kind, $value]) {
            if ($kind === 'ref') {
                $refs[] = (string) $value;
            }
        }

        return array_values(array_unique($refs));
    }

    public static function valid(string $formula): bool
    {
        return self::tokens($formula) !== null;
    }

    /** @param array<string, float> $values  Unknown names count as 0. Returns null for an invalid formula or a division by zero. */
    public static function evaluate(string $formula, array $values): ?float
    {
        $rpn = ($tokens = self::tokens($formula)) === null ? null : self::rpn($tokens);

        if ($rpn === null) {
            return null;
        }

        $stack = [];

        foreach ($rpn as [$kind, $value]) {
            if ($kind === 'num') {
                $stack[] = (float) $value;
            } elseif ($kind === 'ref') {
                $stack[] = (float) ($values[$value] ?? 0);
            } elseif ($value === 'neg') {
                $stack[] = -array_pop($stack);
            } else {
                $b = array_pop($stack);
                $a = array_pop($stack);

                if ($value === '/' && $b == 0) {
                    return null;
                }

                $stack[] = match ($value) {
                    '+' => $a + $b,
                    '-' => $a - $b,
                    '*' => $a * $b,
                    default => $a / $b,
                };
            }
        }

        $result = $stack[0] ?? null;

        return $result !== null && is_finite($result) ? $result : null;
    }

    /** Shunting-yard to postfix; null when brackets or operators do not line up. */
    private static function rpn(array $tokens): ?array
    {
        $out = [];
        $ops = [];
        $expectOperand = true;
        $depth = 0;

        foreach ($tokens as [$kind, $value]) {
            if ($kind !== 'op') {
                if (! $expectOperand) {
                    return null;
                }

                $out[] = [$kind, $value];
                $expectOperand = false;

                continue;
            }

            if ($value === '(') {
                if (! $expectOperand) {
                    return null;
                }

                $ops[] = '(';
                $depth++;

                continue;
            }

            if ($value === ')') {
                if ($expectOperand || $depth === 0) {
                    return null;
                }

                while (($top = array_pop($ops)) !== '(') {
                    $out[] = ['op', $top];
                }

                $depth--;

                continue;
            }

            if ($expectOperand) {
                if ($value !== '-') {
                    return null;
                }

                $ops[] = 'neg';

                continue;
            }

            while ($ops !== [] && end($ops) !== '(' && self::PRECEDENCE[end($ops)] >= self::PRECEDENCE[$value]) {
                $out[] = ['op', array_pop($ops)];
            }

            $ops[] = $value;
            $expectOperand = true;
        }

        if ($expectOperand || $depth !== 0) {
            return null;
        }

        while ($ops !== []) {
            $out[] = ['op', array_pop($ops)];
        }

        return $out;
    }

    /** The number a field contributes: a number field, a numeric option, 1/0 for a checkbox, else 0. */
    public static function number(mixed $answer): float
    {
        if (is_bool($answer)) {
            return $answer ? 1.0 : 0.0;
        }

        $answer = is_scalar($answer) ? strtr(trim((string) $answer), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', ',' => '']) : '';

        return is_numeric($answer) ? (float) $answer : 0.0;
    }

    public static function format(?float $value, int $decimals): string
    {
        return $value === null ? '' : number_format($value, max(0, min(4, $decimals)), '.', '');
    }
}
