<?php

namespace QalamInvoice\Support;

use QalamInvoice\Config;
use QalamSaudiBusiness\Business;

final class Seller
{
    public static function current(): array
    {
        $s = self::business();
        $config = Config::get();
        $scheme = in_array($config['seller_id_scheme'], \QalamInvoice\Zatca\Codes::SELLER_SCHEMES, true) ? $config['seller_id_scheme'] : 'CRN';
        $id = preg_replace('/[^A-Za-z0-9]/', '', (string) $config['seller_id']) ?: ($scheme === 'CRN' ? $s['cr'] : $s['freelance']);
        $title = qalam_setting('general.site_title', config('app.name'));

        return $s + [
            'site' => is_array($title) ? (string) reset($title) : (string) $title,
            'id_scheme' => $scheme,
            'id' => (string) $id,
        ];
    }

    /** Saudi Business holds the seller details; if it is switched off or too old, documents show no seller details instead of failing. */
    private static function business(): array
    {
        return class_exists(Business::class) ? Business::current()->document() : ['name_ar' => '', 'name_en' => '', 'vat' => '', 'cr' => '', 'freelance' => '', 'street' => '', 'building' => '', 'additional' => '', 'district' => '', 'city' => '', 'postal' => '', 'short_address' => '', 'country' => 'SA', 'phone' => '', 'email' => ''];
    }

    public static function missing(string $mode, ?array $s = null): array
    {
        $s ??= self::current();
        $missing = [];

        if (trim($s['name_ar'].$s['name_en']) === '') {
            $missing[] = 'legal_name';
        }

        if ($mode !== 'nontax' && $s['vat'] === '') {
            $missing[] = 'vat_number';
        }

        if ($mode === 'phase2' && ($s['id'] === '' || ! preg_match('/^[A-Za-z0-9]+$/', $s['id']))) {
            $missing[] = $s['id_scheme'] === 'CRN' ? 'cr_number' : 'seller_id';
        }

        foreach (['street' => 'street', 'district' => 'district', 'city' => 'city'] as $key => $label) {
            if ($s[$key] === '') {
                $missing[] = $label;
            }
        }

        if ($mode === 'tax') {
            return array_values(array_diff($missing, ['district']));
        }

        if (! preg_match('/^\d{4}$/', $s['building'])) {
            $missing[] = 'building_number';
        }

        if (! preg_match('/^\d{5}$/', $s['postal'])) {
            $missing[] = 'postal_code';
        }

        return $missing;
    }

    public static function missingMessage(array $missing): string
    {
        $labels = array_map(fn (string $f) => (string) __('qalam-invoice::messages.biz_'.$f), $missing);

        return (string) __('qalam-invoice::messages.err_business', ['fields' => implode(app()->getLocale() === 'ar' ? '، ' : ', ', $labels)]);
    }

    public static function businessUrl(): ?string
    {
        try {
            return class_exists(\QalamSaudiBusiness\Filament\BusinessPage::class) ? \QalamSaudiBusiness\Filament\BusinessPage::getUrl() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function legalName(array $s): string
    {
        return Business::documentName($s, 'ar');
    }

    public static function addressLine(array $s): string
    {
        return Business::documentAddress($s, 'ar');
    }
}
