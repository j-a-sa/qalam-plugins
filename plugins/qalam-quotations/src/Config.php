<?php

namespace QalamQuotations;

use App\Core\Settings\Settings;
use QalamQuotations\Support\Display;

final class Config
{
    public const KEY = 'plugin.qalam-quotations';

    public static function defaults(): array
    {
        return [
            'prefix' => 'Q',
            'validity_days' => 15,
            'paper' => 'A4',
            'accent' => '#0F4C5C',
            'notes_ar' => '',
            'notes_en' => '',
            'terms_ar' => '',
            'terms_en' => '',
            'bank_name' => '',
            'bank_account_name' => '',
            'iban' => '',
            'signatory_name' => '',
            'signatory_title' => '',
            'signature' => null,
            'stamp' => null,
            'email_subject' => 'عرض سعر رقم {number} / Quotation {number}',
            'email_body' => "مرحباً {customer}،\n\nمرفق عرض السعر رقم {number} بقيمة {total}.\n\nHello {customer},\n\nPlease find attached quotation {number} for {total}.",
            'display' => Display::defaults(),
        ];
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), $values));
    }

    public static function prefix(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) self::get()['prefix']) ?? '');

        return $prefix !== '' ? substr($prefix, 0, 8) : 'Q';
    }

    public static function accent(): string
    {
        $accent = (string) self::get()['accent'];

        return preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? $accent : '#0F4C5C';
    }

    public static function paper(): string
    {
        return in_array(self::get()['paper'], ['A4', 'Letter'], true) ? self::get()['paper'] : 'A4';
    }
}
