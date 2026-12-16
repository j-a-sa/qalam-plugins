<?php

namespace QalamForms\Models;

use App\Core\Arabic\ArabicText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use QalamForms\Locales;

/**
 * Per-language texts:
 *  - form:  submit_labels / success_messages = {"ar": "…", "en": "…"}.
 *  - field: labels / placeholders / helps = {"ar": "…", "en": "…"}.
 *  - options: "options" stays the list of default-language options and is what visitors submit
 *           and what submissions store. Translations live in option_labels = {"en": {"<value>": "<label>"}},
 *           keyed by that stable value, so a submission is the same whatever language it came from.
 */
class Form extends Model
{
    public const TYPES = ['text', 'email', 'tel', 'number', 'textarea', 'select', 'radio', 'checkbox', 'date', 'file', 'calculation', 'step', 'items', 'amount'];

    /** Field types that only take part while the form takes payment: priced items and a donation amount. */
    public const PAYMENT_TYPES = ['items', 'amount'];

    /** Field types the visitor does not type into: a page break between steps, and a calculated result. */
    public const INPUTLESS = ['step', 'calculation'];

    /** Files a visitor may attach (CVs, documents, photos), checked by extension and by content. */
    public const FILE_TYPES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];

    public const FILE_MAX_KB = 5120;

    /** Field texts: the key a field has in one language => its per-language key. */
    public const FIELD_TEXTS = ['label' => 'labels', 'placeholder' => 'placeholders', 'help' => 'helps'];

    /** Form texts stored per language. */
    public const FORM_TEXTS = ['submit_labels', 'success_messages'];

    protected $table = 'qalam_forms_forms';

    protected $fillable = ['name', 'slug', 'fields', 'notify_email', 'submit_labels', 'success_messages', 'redirect_url', 'store_submissions', 'is_active', 'webhook_url', 'payment'];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'submit_labels' => 'array',
            'success_messages' => 'array',
            'store_submissions' => 'boolean',
            'is_active' => 'boolean',
            'payment' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        // Submissions go with the form through the database cascade, which skips their file clean-up.
        static::deleting(fn (Form $form) => $form->submissions()->each(fn ($submission) => $submission->delete()));
        static::saving(function (Form $form) {
            $base = ArabicText::slug((string) ($form->slug ?: $form->name)) ?: 'form';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($form->getKey())->exists()) {
                $slug = $base.'-'.$i++;
            }

            $form->slug = $slug;
            $form->webhook_url = trim((string) $form->webhook_url) ?: null;

            if ($form->webhook_url !== null && ! filled($form->webhook_secret)) {
                $form->webhook_secret = \Illuminate\Support\Str::random(40);
            }

            $form->fields = array_values(array_map(function (array $field) {
                $field = self::localizeField($field);

                return array_merge($field, [
                    'name' => ArabicText::slug((string) ($field['name'] ?? '')) ?: 'field-'.substr(md5((string) (current((array) ($field['labels'] ?? [])) ?: uniqid())), 0, 6),
                ]);
            }, array_filter((array) $form->fields, 'is_array')));

            foreach (self::FORM_TEXTS as $column) {
                $form->{$column} = self::cleanMap($form->{$column}) ?: null;
            }
        });
    }

    /**
     * Normalizes one field: its per-language texts trimmed (empty ones dropped), and option
     * translations given as text (one line per option, in the order of the default options)
     * turned into {value: label}. Idempotent.
     */
    public static function localizeField(array $field): array
    {
        foreach (self::FIELD_TEXTS as $single => $key) {
            $map = self::cleanMap($field[$key] ?? []);
            unset($field[$single], $field[$key]);

            if ($map !== []) {
                $field[$key] = $map;
            }
        }

        $values = self::options($field['options'] ?? null);
        $translations = [];

        foreach ((array) ($field['option_labels'] ?? []) as $code => $items) {
            if (is_string($items)) {
                $lines = preg_split('/\r\n|\r|\n/', $items) ?: [];
                $items = [];

                foreach ($values as $i => $value) {
                    $items[$value] = $lines[$i] ?? '';
                }
            }

            $items = collect(is_array($items) ? $items : [])
                ->map(fn ($label) => is_scalar($label) ? trim((string) $label) : '')
                ->filter(fn (string $label, $value) => $label !== '' && in_array((string) $value, $values, true))
                ->all();

            if ($items !== []) {
                $translations[(string) $code] = $items;
            }
        }

        if ($translations === []) {
            unset($field['option_labels']);
        } else {
            $field['option_labels'] = $translations;
        }

        return $field;
    }

    /**
     * A field with its texts in one language: label, placeholder and help resolved
     * (visitor's language → default language), plus "choices": the stable
     * option values with their label in that language.
     *
     * @return array<string, mixed>
     */
    public static function fieldIn(array $field, ?string $locale = null): array
    {
        $default = Locales::default();
        $field = self::localizeField($field);
        $locale ??= app()->getLocale();

        foreach (self::FIELD_TEXTS as $single => $key) {
            $field[$single] = self::pick((array) ($field[$key] ?? []), $locale, $default) ?? '';
        }

        if (trim($field['label']) === '') {
            $field['label'] = (string) (current((array) ($field['labels'] ?? [])) ?: ($field['name'] ?? ''));
        }

        $labels = (array) ($field['option_labels'] ?? []);
        $field['choices'] = array_map(fn (string $value) => [
            'value' => $value,
            'label' => (string) ($labels[$locale][$value] ?? $labels[$default][$value] ?? $value),
        ], self::options($field['options'] ?? null));

        return $field;
    }

    /**
     * The stable value of a select/radio answer: the default-language option itself, or the option
     * whose translated label (in the visitor's language) was sent. Anything else is returned as is
     * and fails validation.
     */
    public static function optionValue(array $field, string $answer, ?string $locale = null): string
    {
        $choices = self::fieldIn($field, $locale)['choices'];

        foreach ($choices as $choice) {
            if ($choice['value'] === $answer) {
                return $answer;
            }
        }

        foreach ($choices as $choice) {
            if ($choice['label'] === $answer) {
                return $choice['value'];
            }
        }

        return $answer;
    }

    /** @return list<array<string, mixed>> */
    public function localizedFields(?string $locale = null): array
    {
        return array_values(array_map(fn (array $field) => self::fieldIn($field, $locale), array_filter((array) $this->fields, 'is_array')));
    }

    /** Visitor's language → default language → built-in "Send" in the visitor's language. */
    public function submitLabel(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return self::pick((array) ($this->submit_labels ?? []), $locale) ?? (string) __('qalam-forms::messages.send', [], $locale);
    }

    /** Visitor's language → default language → built-in thank-you text in the visitor's language. */
    public function successMessage(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return self::pick((array) ($this->success_messages ?? []), $locale) ?? (string) __('qalam-forms::messages.sent', [], $locale);
    }

    /** locale → default locale → null (the caller then uses its built-in text). */
    public static function pick(array $map, string $locale, ?string $default = null): ?string
    {
        foreach (array_unique([$locale, $default ?? Locales::default()]) as $code) {
            $value = trim((string) (is_scalar($map[$code] ?? null) ? $map[$code] : ''));

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /** @return array<string, string> trimmed, empties dropped */
    public static function cleanMap(mixed $map): array
    {
        $map = is_array($map) ? $map : [];
        $clean = [];

        foreach ($map as $code => $value) {
            $value = is_scalar($value) ? trim((string) $value) : '';

            if ($value !== '') {
                $clean[(string) $code] = $value;
            }
        }

        return $clean;
    }

    /**
     * Normalize select/radio options from a newline-separated string or an array:
     * trimmed, empties dropped, duplicates removed.
     *
     * @return list<string>
     */
    public static function options(mixed $value): array
    {
        $items = is_array($value) ? $value : (preg_split('/\r\n|\r|\n/', (string) $value) ?: []);
        $items = array_map(fn ($item) => is_scalar($item) ? trim((string) $item) : '', $items);

        return array_values(array_unique(array_filter($items, fn (string $item) => $item !== '')));
    }

    public static function width(array $field): string
    {
        return ($field['width'] ?? 'full') === 'half' ? 'half' : 'full';
    }

    /** Whether visitors pay when they send this form: the owner turned it on and Qalam Payments can take the money. */
    public function takesPayment(): bool
    {
        return ! empty($this->payment['enabled']) && \QalamForms\Payments\Payments::available();
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function field(string $name): ?array
    {
        foreach ((array) $this->fields as $field) {
            if (($field['name'] ?? null) === $name) {
                return $field;
            }
        }

        return null;
    }
}
