<?php

namespace QalamForms;

/**
 * Ready-made forms offered when a new form is created. Texts come in Arabic and English and are
 * filed under the site's languages; choice options are written in the default language, with the
 * other language as their translation.
 */
final class Templates
{
    public const KEYS = ['contact', 'quote', 'job', 'event', 'order'];

    /** @return array{name: string, fields: list<array<string, mixed>>}|null */
    public static function get(string $key): ?array
    {
        $fields = match ($key) {
            'contact' => [
                self::field('name', 'text', 'الاسم', 'Name', ['required' => true, 'width' => 'half']),
                self::field('email', 'email', 'البريد الإلكتروني', 'Email', ['required' => true, 'width' => 'half']),
                self::field('phone', 'tel', 'رقم الجوال', 'Mobile number'),
                self::field('message', 'textarea', 'رسالتك', 'Your message', ['required' => true]),
            ],
            'quote' => [
                self::field('name', 'text', 'الاسم', 'Name', ['required' => true, 'width' => 'half']),
                self::field('company', 'text', 'الجهة أو الشركة', 'Company or organisation', ['width' => 'half']),
                self::field('email', 'email', 'البريد الإلكتروني', 'Email', ['required' => true, 'width' => 'half']),
                self::field('phone', 'tel', 'رقم الجوال', 'Mobile number', ['required' => true, 'width' => 'half']),
                self::field('service', 'select', 'الخدمة المطلوبة', 'Service needed', ['required' => true], [['تصميم', 'Design'], ['تطوير', 'Development'], ['استشارة', 'Consulting'], ['أخرى', 'Other']]),
                self::field('budget', 'select', 'الميزانية التقريبية', 'Approximate budget', [], [['أقل من 5,000', 'Under 5,000'], ['5,000 – 20,000', '5,000 – 20,000'], ['أكثر من 20,000', 'Over 20,000']]),
                self::field('details', 'textarea', 'تفاصيل الطلب', 'Request details', ['required' => true]),
            ],
            'job' => [
                self::field('name', 'text', 'الاسم الكامل', 'Full name', ['required' => true, 'width' => 'half']),
                self::field('email', 'email', 'البريد الإلكتروني', 'Email', ['required' => true, 'width' => 'half']),
                self::field('phone', 'tel', 'رقم الجوال', 'Mobile number', ['required' => true, 'width' => 'half']),
                self::field('position', 'text', 'الوظيفة المتقدَّم لها', 'Position applied for', ['required' => true, 'width' => 'half']),
                self::field('experience', 'number', 'سنوات الخبرة', 'Years of experience', ['width' => 'half']),
                self::field('cv', 'file', 'السيرة الذاتية', 'CV', ['required' => true]),
                self::field('cover', 'textarea', 'نبذة عنك', 'About you'),
            ],
            'event' => [
                self::field('step-details', 'step', 'بياناتك', 'Your details'),
                self::field('name', 'text', 'الاسم', 'Name', ['required' => true, 'width' => 'half']),
                self::field('email', 'email', 'البريد الإلكتروني', 'Email', ['required' => true, 'width' => 'half']),
                self::field('phone', 'tel', 'رقم الجوال', 'Mobile number', ['required' => true]),
                self::field('step-attendance', 'step', 'الحضور', 'Attendance'),
                self::field('attendees', 'number', 'عدد الحضور', 'Number of attendees', ['required' => true, 'width' => 'half']),
                self::field('session', 'radio', 'الفترة', 'Session', ['required' => true], [['صباحية', 'Morning'], ['مسائية', 'Evening']]),
                self::field('notes', 'textarea', 'ملاحظات', 'Notes'),
            ],
            'order' => [
                self::field('name', 'text', 'الاسم', 'Name', ['required' => true, 'width' => 'half']),
                self::field('phone', 'tel', 'رقم الجوال', 'Mobile number', ['required' => true, 'width' => 'half']),
                self::field('package', 'select', 'الباقة (السعر للوحدة)', 'Package (price per unit)', ['required' => true, 'width' => 'half'], [['100', '100'], ['250', '250'], ['500', '500']]),
                self::field('quantity', 'number', 'الكمية', 'Quantity', ['required' => true, 'width' => 'half']),
                self::field('total', 'calculation', 'الإجمالي التقديري', 'Estimated total', ['formula' => '{package} * {quantity}', 'decimals' => 2]),
                self::field('notes', 'textarea', 'ملاحظات', 'Notes'),
            ],
            default => null,
        };

        if ($fields === null) {
            return null;
        }

        return ['name' => (string) __('qalam-forms::messages.templates.'.$key), 'fields' => $fields];
    }

    /** @param list<array{0: string, 1: string}> $options pairs of [Arabic, English] */
    private static function field(string $name, string $type, string $ar, string $en, array $extra = [], array $options = []): array
    {
        $locales = array_keys(Locales::editable());
        $default = Locales::default();
        $texts = ['ar' => $ar, 'en' => $en];
        $labels = array_intersect_key($texts, array_flip($locales)) ?: [$default => $texts[$default] ?? $ar];
        $field = ['name' => $name, 'type' => $type, 'width' => 'full', 'required' => false, 'labels' => $labels];

        if ($options !== []) {
            $field['options'] = implode("\n", array_column($options, $default === 'en' ? 1 : 0));

            foreach ($locales as $code) {
                if ($code !== $default && in_array($code, ['ar', 'en'], true)) {
                    $field['option_labels'][$code] = implode("\n", array_column($options, $code === 'en' ? 1 : 0));
                }
            }
        }

        return array_merge($field, $extra);
    }
}
