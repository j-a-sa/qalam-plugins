<?php

namespace QalamSaudiBusiness;

use App\Core\Settings\Settings;

final class Config
{
    public const KEY = 'plugin.qalam-saudi-business';

    /** Asked first on the settings page: a Saudi business keeps the Saudi formats and checks, any other uses general details. */
    public const REGIONS = ['saudi', 'international'];

    public static function defaults(): array
    {
        return [
            'region' => '',
            'legal_name_ar' => '',
            'legal_name_en' => '',
            'entity' => 'company',
            'cr_number' => '',
            'freelance_number' => '',
            'vat_number' => '',
            'sbc_url' => '',
            'building_number' => '',
            'street' => '',
            'district' => '',
            'city' => '',
            'postal_code' => '',
            'additional_number' => '',
            'short_address' => '',
            'map_url' => '',
            'registration_number' => '',
            'tax_id' => '',
            'address_line_2' => '',
            'state' => '',
            'country' => '',
            'currency' => 'SAR',
            'vat_registered' => true,
            'vat_rate' => 15,
            'prices_include_vat' => true,
            'phone' => '',
            'email' => '',
            'footer' => true,
            'footer_items' => ['legal_name', 'cr', 'vat'],
            'badges' => true,
            'badge_items' => ['cr', 'vat', 'sbc'],
            'schema' => true,
        ];
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);
        $config = array_replace(self::defaults(), is_array($stored) ? $stored : []);

        if (! in_array($config['region'], self::REGIONS, true)) {
            $config['region'] = self::savedSaudiDetails($config) ? 'saudi' : '';
        }

        return $config;
    }

    /** Sites set up before the Saudi / international choice existed and that filled in Saudi details are Saudi. */
    private static function savedSaudiDetails(array $config): bool
    {
        foreach (['cr_number', 'vat_number', 'building_number', 'short_address', 'freelance_number'] as $key) {
            if (trim((string) $config[$key]) !== '') {
                return true;
            }
        }

        return false;
    }

    /** Saudi businesses trade in SAR; others in the currency chosen here. Null until the region is chosen. */
    public static function currency(): ?string
    {
        $config = self::get();

        return match ($config['region']) {
            'saudi' => 'SAR',
            'international' => strtoupper((string) $config['currency']) ?: 'SAR',
            default => null,
        };
    }

    /** The VAT settings the store, invoices and quotations share. Null until the region is chosen. */
    public static function vat(): ?array
    {
        $config = self::get();

        if ($config['region'] === '') {
            return null;
        }

        return [
            'registered' => (bool) $config['vat_registered'],
            'rate' => max(0.0, min(100.0, (float) $config['vat_rate'])),
            'inclusive' => (bool) $config['prices_include_vat'],
        ];
    }

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), $values));
    }
}
