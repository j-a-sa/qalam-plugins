<?php

namespace QalamForms;

/**
 * Conditional fields: a field may show only when another field equals a value, differs from it,
 * has any value or is empty. The browser hides such fields as the visitor types, and the server
 * applies the same rule, so a hidden field is never required, validated or stored. A field whose
 * condition points at a hidden field is hidden too.
 */
final class Conditions
{
    public const OPERATORS = ['equals', 'not_equals', 'filled', 'empty'];

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $values  submitted values by field name (select/radio as their stored option value)
     * @return array<string, true> names of the fields that apply to this submission
     */
    public static function visible(array $fields, array $values): array
    {
        $byName = [];

        foreach ($fields as $field) {
            if (is_array($field) && ($field['name'] ?? '') !== '') {
                $byName[(string) $field['name']] = $field;
            }
        }

        $memo = [];
        $check = function (string $name, int $depth) use (&$check, &$memo, $byName, $values): bool {
            if (isset($memo[$name])) {
                return $memo[$name];
            }

            $target = self::target($byName[$name] ?? []);

            if ($target === null || ! isset($byName[$target]) || $target === $name || $depth > 20) {
                return $memo[$name] = true;
            }

            return $memo[$name] = $check($target, $depth + 1) && self::matches($byName[$name], $values[$target] ?? null);
        };

        $visible = [];

        foreach (array_keys($byName) as $name) {
            if ($check($name, 0)) {
                $visible[$name] = true;
            }
        }

        return $visible;
    }

    public static function target(array $field): ?string
    {
        $target = trim((string) ($field['show_if_field'] ?? ''));

        return $target === '' ? null : $target;
    }

    public static function operator(array $field): string
    {
        $operator = (string) ($field['show_if_operator'] ?? 'equals');

        return in_array($operator, self::OPERATORS, true) ? $operator : 'equals';
    }

    public static function matches(array $field, mixed $value): bool
    {
        $actual = is_bool($value) ? ($value ? '1' : '') : (is_scalar($value) ? trim((string) $value) : '');
        $expected = trim((string) ($field['show_if_value'] ?? ''));

        return match (self::operator($field)) {
            'filled' => $actual !== '',
            'empty' => $actual === '',
            'not_equals' => mb_strtolower($actual) !== mb_strtolower($expected),
            default => mb_strtolower($actual) === mb_strtolower($expected),
        };
    }

    /** data-* attributes for the field's wrapper in the form, or an empty string. */
    public static function attributes(array $field): string
    {
        $target = self::target($field);

        if ($target === null) {
            return '';
        }

        return ' data-qf-if="'.e($target).'" data-qf-op="'.e(self::operator($field)).'" data-qf-val="'.e(trim((string) ($field['show_if_value'] ?? ''))).'"';
    }
}
