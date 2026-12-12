<?php

namespace QalamInvoice;

use App\Core\Settings\Settings;
use QalamInvoice\Support\Display;

final class Config
{
    public const KEY = 'plugin.qalam-invoice';

    public const MODES = ['nontax', 'phase1', 'phase2', 'tax'];

    /** Saudi businesses use the ZATCA modes; a business elsewhere gets a plain tax invoice without the ZATCA QR. */
    public static function modes(): array
    {
        return self::international() ? ['nontax', 'tax'] : ['nontax', 'phase1', 'phase2'];
    }

    public static function international(): bool
    {
        return class_exists(\QalamSaudiBusiness\Business::class)
            && ! \QalamSaudiBusiness\Business::current()->isSaudi();
    }

    public const ENVIRONMENTS = ['sandbox', 'simulation', 'production'];

    public static function defaults(): array
    {
        return [
            'mode' => 'phase1',
            'default_scope' => 'standard',
            'prefix_invoice' => 'INV',
            'prefix_credit' => 'CRN',
            'prefix_debit' => 'DBN',
            'payment_means' => '10',
            'due_days' => 0,
            'paper' => 'A4',
            'accent' => '#0F4C5C',
            'seller_id_scheme' => 'CRN',
            'seller_id' => '',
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
            'email_subject' => 'فاتورة رقم {number} / Invoice {number}',
            'email_body' => "مرحباً {customer}،\n\nمرفق الفاتورة رقم {number} بقيمة {total}.\n\nHello {customer},\n\nPlease find attached invoice {number} for {total}.",
            'display' => Display::defaults(),
            'environment' => 'sandbox',
            'egs_common_name' => '',
            'egs_org_unit' => '',
            'egs_location' => '',
            'egs_industry' => '',
            'egs_invoice_types' => '1100',
            'store_invoices' => false,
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

    public static function mode(): string
    {
        $mode = (string) self::get()['mode'];
        $mode = in_array($mode, self::MODES, true) ? $mode : 'phase1';

        if (self::international()) {
            return $mode === 'nontax' ? 'nontax' : 'tax';
        }

        return $mode === 'tax' ? 'phase1' : $mode;
    }

    public static function environment(): string
    {
        $env = (string) self::get()['environment'];

        return in_array($env, self::ENVIRONMENTS, true) ? $env : 'sandbox';
    }

    public static function invoiceTypes(): string
    {
        $types = (string) self::get()['egs_invoice_types'];

        return in_array($types, ['1100', '1000', '0100'], true) ? $types : '1100';
    }

    public static function scopes(): array
    {
        if (self::mode() !== 'phase2') {
            return ['standard', 'simplified'];
        }

        return match (self::invoiceTypes()) {
            '1000' => ['standard'],
            '0100' => ['simplified'],
            default => ['standard', 'simplified'],
        };
    }

    public static function prefix(string $kind): string
    {
        $raw = (string) (self::get()['prefix_'.$kind] ?? '');
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? '');

        return $prefix !== '' ? substr($prefix, 0, 8) : ['invoice' => 'INV', 'credit' => 'CRN', 'debit' => 'DBN'][$kind];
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
