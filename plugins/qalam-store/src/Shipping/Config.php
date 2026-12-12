<?php

namespace QalamStore\Shipping;

use App\Core\Security\Secrets;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Log;

/**
 * Shipping carrier settings, kept apart from the plugin's settings.json fields so the generic plugin
 * settings page never overwrites them. Secrets are stored as "enc:<encrypted>" like plugin password
 * fields (Plugin::secret()) and never go back to the browser.
 */
final class Config
{
    public const KEY = 'qalam-store.shipping';

    public const SECRETS = ['smsa_api_key', 'aramex_password', 'aramex_account_pin'];

    public const SHIPPER = ['shipper_name', 'shipper_phone', 'shipper_email', 'shipper_city', 'shipper_district', 'shipper_street', 'shipper_building', 'shipper_postal_code'];

    public static function defaults(): array
    {
        return [
            'smsa_enabled' => false,
            'smsa_test' => true,
            'smsa_api_key' => '',
            'smsa_service' => 'EDDL',
            'aramex_enabled' => false,
            'aramex_test' => true,
            'aramex_username' => '',
            'aramex_password' => '',
            'aramex_account_number' => '',
            'aramex_account_pin' => '',
            'aramex_account_entity' => '',
            'aramex_account_country' => 'SA',
            'aramex_product_type' => 'ONP',
            'default_weight' => 1,
            'shipper_name' => '',
            'shipper_phone' => '',
            'shipper_email' => '',
            'shipper_city' => '',
            'shipper_district' => '',
            'shipper_street' => '',
            'shipper_building' => '',
            'shipper_postal_code' => '',
        ];
    }

    /** The stored settings, secrets still encrypted. */
    public static function stored(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), array_intersect_key(is_array($stored) ? $stored : [], self::defaults()));
    }

    /**
     * The settings carriers work with: secrets decrypted in memory only. Values in $state (the settings
     * form, for "Test connection") win, except blank secrets, which keep the saved ones.
     */
    public static function resolved(?array $state = null): array
    {
        $stored = self::stored();
        $values = array_replace($stored, array_intersect_key((array) $state, self::defaults()));

        foreach (self::SECRETS as $key) {
            $typed = trim((string) ($state[$key] ?? ''));
            $values[$key] = $typed !== '' ? $typed : (string) self::decrypt($key, $stored[$key]);
        }

        return $values;
    }

    public static function hasSecret(string $key): bool
    {
        return self::decrypt($key, self::stored()[$key] ?? '') !== '';
    }

    /** Saves the form: a blank secret keeps the saved one, anything typed is stored encrypted. */
    public static function save(array $state): void
    {
        $stored = self::stored();
        $values = array_replace($stored, array_intersect_key($state, self::defaults()));

        foreach (self::SECRETS as $key) {
            $typed = trim((string) ($state[$key] ?? ''));
            $values[$key] = $typed !== '' ? Secrets::encrypt($typed) : Secrets::encryptOnce($stored[$key] ?? '');
        }

        foreach (['smsa_enabled', 'smsa_test', 'aramex_enabled', 'aramex_test'] as $key) {
            $values[$key] = (bool) $values[$key];
        }

        $values['default_weight'] = max(0.1, min(1000, round((float) $values['default_weight'], 3)));

        app(Settings::class)->set(self::KEY, $values);
    }

    /** The shipper (the store's own address): the values entered here, else the national address in Qalam Business. */
    public static function shipper(?array $values = null): array
    {
        $values ??= self::stored();
        $business = self::business();
        $shipper = [];

        foreach (self::SHIPPER as $key) {
            $value = trim((string) ($values[$key] ?? ''));
            $shipper[substr($key, 8)] = $value !== '' ? $value : ($business[$key] ?? '');
        }

        $shipper['country'] = 'SA';

        return $shipper;
    }

    /** The national address and contact details from Qalam Business, as shipper_* fields (empty without it). */
    public static function business(): array
    {
        if (! class_exists(\QalamSaudiBusiness\Business::class) || ! method_exists(\QalamSaudiBusiness\Business::class, 'document')) {
            return [];
        }

        try {
            $business = \QalamSaudiBusiness\Business::current();
            $document = $business->document();
        } catch (\Throwable) {
            return [];
        }

        return array_filter([
            'shipper_name' => trim((string) ($document['name_ar'] ?: $document['name_en'])),
            'shipper_phone' => trim((string) $document['phone']),
            'shipper_email' => trim((string) $document['email']),
            'shipper_city' => trim((string) $document['city']),
            'shipper_district' => trim((string) $document['district']),
            'shipper_street' => trim((string) $document['street']),
            'shipper_building' => trim((string) $document['building']),
            'shipper_postal_code' => trim((string) $document['postal']),
        ], fn (string $value) => $value !== '');
    }

    private static function decrypt(string $key, mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        $plain = Secrets::decrypt(trim($value));

        if ($plain === null) {
            Log::warning('Store shipping secret cannot be decrypted; it must be entered again', ['key' => $key]);

            return '';
        }

        return trim($plain);
    }
}
