<?php

namespace QalamForms\Payments;

use App\Core\Business\Currency;
use App\Plugins\PluginManager;
use QalamForms\Models\Form;

/**
 * Order and donation forms paid through Qalam Payments. The amount is always worked out on the server
 * from the form's own settings and the visitor's answers: a fixed amount, a number or calculated field,
 * a priced items field or a donation amount field. Amounts are kept in hundredths (halalas).
 */
final class Payments
{
    public const MAX = 99999999;

    public const SOURCES = ['fixed', 'field'];

    public const MAX_QUANTITY = 100;

    /** Qalam Payments is active, off the demo, and the gateway the owner picked has its details filled in. */
    public static function available(): bool
    {
        return self::provider() !== null;
    }

    /** @return \QalamPayments\Providers\Provider|null */
    public static function provider(?string $id = null): ?object
    {
        $manager = app(PluginManager::class);

        if (config('qalam.demo.enabled') || ! $manager->isActive('qalam-payments') || ! class_exists(\QalamPayments\Plugin::class)) {
            return null;
        }

        $plugin = $manager->instance('qalam-payments');

        if (! $plugin instanceof \QalamPayments\Plugin) {
            return null;
        }

        return $plugin->provider($id ?? $plugin->active());
    }

    public static function currency(): string
    {
        return Currency::code();
    }

    public static function format(int $minor): string
    {
        return Currency::format($minor);
    }

    /** A decimal amount such as "25" or "12.50" in hundredths, or null when it is not a plain amount. */
    public static function minor(mixed $value): ?int
    {
        $value = is_scalar($value) ? strtr(trim((string) $value), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', ',' => '']) : '';

        if (! preg_match('/^\d{1,9}(\.\d{1,2})?$/D', $value)) {
            return null;
        }

        return (int) round(((float) $value) * 100);
    }

    public static function decimal(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    /**
     * The priced items of an items field, in the visitor's language. Each option line is "name | price";
     * lines without a valid price are left out.
     *
     * @return list<array{value: string, name: string, price: int}>
     */
    public static function items(array $field, ?string $locale = null): array
    {
        $items = [];
        $shown = array_values(Form::fieldIn($field, $locale)['choices']);

        foreach (array_values(Form::fieldIn($field, \QalamForms\Locales::default())['choices']) as $position => $choice) {
            $parts = explode('|', $choice['value']);
            $price = count($parts) > 1 ? self::minor(array_pop($parts)) : null;

            if ($price === null || $price <= 0) {
                continue;
            }

            $label = (string) ($shown[$position]['label'] ?? $choice['label']);
            $name = trim(explode('|', $label)[0]) ?: trim(explode('|', $choice['label'])[0]) ?: trim(implode('|', $parts));
            $items[] = ['value' => $choice['value'], 'name' => $name, 'price' => $price];
        }

        return $items;
    }

    /** @return list<int> the preset amounts of a donation field, in hundredths */
    public static function presets(array $field): array
    {
        $presets = array_map(fn (string $line) => self::minor($line), Form::options($field['presets'] ?? null));

        return array_values(array_unique(array_filter($presets, fn (?int $amount) => $amount !== null && $amount > 0 && $amount <= self::MAX)));
    }

    /** @return array{0: int, 1: int} the smallest and largest custom amount a donation field accepts, in hundredths */
    public static function range(array $field): array
    {
        $min = self::minor($field['min'] ?? null) ?? 100;
        $max = self::minor($field['max'] ?? null) ?? self::MAX;

        return [max(1, $min), min(self::MAX, max($min, $max))];
    }

    /**
     * Reads an items field answer: quantities by item position. Returns [text, amount] or a string error key.
     *
     * @return array{0: string, 1: int}|string
     */
    public static function readItems(array $field, mixed $answer, string $locale): array|string
    {
        $items = self::items($field, $locale);
        $answer = is_array($answer) ? $answer : [];
        $withQuantity = ! empty($field['quantity']);
        $lines = [];
        $total = 0;

        foreach ($answer as $index => $quantity) {
            if (! is_scalar($quantity) || ! preg_match('/^\d{1,3}$/D', trim((string) $quantity))) {
                return 'invalid';
            }

            $quantity = (int) $quantity;

            if ($quantity === 0) {
                continue;
            }

            if (! isset($items[$index]) || ! is_int($index) || $quantity > ($withQuantity ? self::MAX_QUANTITY : 1)) {
                return 'invalid';
            }

            $item = $items[$index];
            $total += $item['price'] * $quantity;
            $lines[] = $item['name'].($withQuantity ? ' × '.$quantity : '').' ('.self::decimal($item['price'] * $quantity).')';
        }

        if ($total > self::MAX) {
            return 'invalid';
        }

        return [implode(', ', $lines), $total];
    }

    /**
     * Reads a donation answer: one of the preset amounts, or "other" with a custom amount inside the
     * field's range when custom amounts are allowed. Returns the amount, null when nothing was chosen,
     * or a string error key.
     */
    public static function readAmount(array $field, mixed $choice, mixed $custom): int|string|null
    {
        $choice = is_scalar($choice) ? trim((string) $choice) : '';

        if ($choice === '') {
            return null;
        }

        if ($choice === 'other') {
            if (empty($field['custom'])) {
                return 'invalid';
            }

            $amount = self::minor($custom);
            [$min, $max] = self::range($field);

            if ($amount === null) {
                return is_scalar($custom) && trim((string) $custom) === '' ? null : 'invalid';
            }

            return $amount < $min || $amount > $max ? 'out_of_range' : $amount;
        }

        $amount = self::minor($choice);

        return $amount !== null && in_array($amount, self::presets($field), true) ? $amount : 'invalid';
    }

    /**
     * The amount to charge, in hundredths, from the form's payment settings and the numbers the
     * submission worked out (calculated fields, priced items and donation amounts included).
     * Null when it cannot be worked out.
     *
     * @param  array<string, float>  $numbers
     */
    public static function amount(Form $form, array $numbers): ?int
    {
        $settings = (array) $form->payment;

        if (($settings['source'] ?? 'fixed') === 'field') {
            $name = (string) ($settings['field'] ?? '');

            if ($name === '' || ! array_key_exists($name, $numbers)) {
                return null;
            }

            $amount = (int) round($numbers[$name] * 100);
        } else {
            $amount = self::minor($settings['amount'] ?? null);
        }

        return $amount !== null && $amount > 0 && $amount <= self::MAX ? $amount : null;
    }

    /** The number a payment field adds to calculations, from what the submission stored for it. */
    public static function number(array $item): float
    {
        return isset($item['amount']) ? ((int) $item['amount']) / 100 : 0.0;
    }

    /** Fields the amount can come from: numbers, calculations, priced items and donation amounts. */
    public static function amountFields(array $fields): array
    {
        return collect($fields)->filter(fn ($field) => is_array($field) && in_array($field['type'] ?? '', ['number', 'calculation', ...Form::PAYMENT_TYPES], true) && filled($field['name'] ?? null))
            ->mapWithKeys(fn (array $field) => [(string) $field['name'] => Form::pick((array) ($field['labels'] ?? []), app()->getLocale()) ?? (string) $field['name']])
            ->all();
    }
}
