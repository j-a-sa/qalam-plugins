<?php

namespace QalamSaudiBusiness;

class Business
{
    public function __construct(private array $config) {}

    public static function current(): self
    {
        return new self(Config::get());
    }

    /** True unless the owner chose an international (non-Saudi) business; sites from before the choice stay Saudi. */
    public function isSaudi(): bool
    {
        return ($this->config['region'] ?? '') !== 'international';
    }

    private static function clean(mixed $value, int $max = 40): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) $value)), 0, $max);
    }

    public function legalName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $ar = trim((string) $this->config['legal_name_ar']);
        $en = trim((string) $this->config['legal_name_en']);

        return $locale === 'ar' ? ($ar ?: $en) : ($en ?: $ar);
    }

    public function cr(): string
    {
        if (! $this->isSaudi()) {
            return self::clean($this->config['registration_number']);
        }

        return Saudi::validCr($this->config['cr_number']) ? Saudi::digits($this->config['cr_number']) : '';
    }

    public function vat(): string
    {
        if (! $this->isSaudi()) {
            return self::clean($this->config['tax_id']);
        }

        return Saudi::validVat($this->config['vat_number']) ? Saudi::digits($this->config['vat_number']) : '';
    }

    public function freelance(): string
    {
        if (! $this->isSaudi()) {
            return '';
        }

        return trim((string) $this->config['freelance_number']);
    }

    public function sbc(): ?string
    {
        if (! $this->isSaudi()) {
            return null;
        }

        return Saudi::businessLink($this->config['sbc_url']);
    }

    public function address(): array
    {
        $c = $this->config;

        if (! $this->isSaudi()) {
            return array_filter([
                'street' => self::clean($c['street'], 160),
                'line_2' => self::clean($c['address_line_2'], 160),
                'city' => self::clean($c['city'], 80),
                'state' => self::clean($c['state'], 80),
                'postal_code' => self::clean($c['postal_code'], 20),
                'country' => self::clean($c['country'], 80),
            ], fn ($v) => $v !== '');
        }

        return array_filter([
            'building_number' => Saudi::digits($c['building_number']),
            'street' => trim((string) $c['street']),
            'district' => trim((string) $c['district']),
            'city' => trim((string) $c['city']),
            'postal_code' => Saudi::validPostalCode($c['postal_code']) ? Saudi::digits($c['postal_code']) : '',
            'additional_number' => Saudi::digits($c['additional_number']),
            'short_address' => Saudi::validShortAddress($c['short_address']) ? strtoupper(preg_replace('/\s/', '', (string) $c['short_address'])) : '',
        ], fn ($v) => $v !== '');
    }

    public function addressLine(): string
    {
        $a = $this->address();

        if (! $this->isSaudi()) {
            return implode(', ', array_filter([$a['street'] ?? '', $a['line_2'] ?? '', trim(implode(' ', array_filter([$a['city'] ?? '', $a['state'] ?? '', $a['postal_code'] ?? '']))), $a['country'] ?? '']));
        }

        $street = trim(($a['building_number'] ?? '').' '.($a['street'] ?? ''));
        $city = trim(($a['city'] ?? '').' '.($a['postal_code'] ?? ''));
        $parts = array_filter([$street, $a['district'] ?? '', $city]);
        $line = implode(app()->getLocale() === 'ar' ? '، ' : ', ', $parts);

        if (isset($a['additional_number'])) {
            $line .= ($line !== '' ? ' — ' : '').__('qalam-saudi-business::messages.additional_short').' '.$a['additional_number'];
        }

        return $line;
    }

    /**
     * The seller block every business document uses (invoice, quotation, store order): the same keys the
     * invoice plugin stores with each invoice, so stored documents and new ones read alike.
     *
     * @return array{name_ar: string, name_en: string, vat: string, cr: string, freelance: string, street: string, building: string, additional: string, district: string, city: string, postal: string, short_address: string, country: string, phone: string, email: string}
     */
    public function document(): array
    {
        $c = $this->config;

        if (! $this->isSaudi()) {
            $a = $this->address();

            return [
                'name_ar' => trim((string) $c['legal_name_ar']),
                'name_en' => trim((string) $c['legal_name_en']),
                'vat' => $this->vat(),
                'cr' => $this->cr(),
                'freelance' => '',
                'street' => $a['street'] ?? '',
                'building' => '',
                'additional' => '',
                'district' => $a['line_2'] ?? '',
                'city' => trim(($a['city'] ?? '').' '.($a['state'] ?? '')),
                'postal' => $a['postal_code'] ?? '',
                'short_address' => '',
                'country' => $a['country'] ?? '',
                'phone' => trim((string) $c['phone']),
                'email' => $this->email(),
            ];
        }

        $latin = fn (mixed $value) => \App\Core\Arabic\ArabicText::toLatinDigits((string) $value);

        return [
            'name_ar' => trim((string) $c['legal_name_ar']),
            'name_en' => trim((string) $c['legal_name_en']),
            'vat' => $this->vat(),
            'cr' => $this->cr(),
            'freelance' => preg_replace('/[^A-Za-z0-9]/', '', $latin($c['freelance_number'])) ?? '',
            'street' => trim((string) $c['street']),
            'building' => Saudi::digits($c['building_number']),
            'additional' => Saudi::digits($c['additional_number']),
            'district' => trim((string) $c['district']),
            'city' => trim((string) $c['city']),
            'postal' => Saudi::digits($c['postal_code']),
            'short_address' => strtoupper(preg_replace('/\s/', '', (string) $c['short_address']) ?? ''),
            'country' => 'SA',
            'phone' => trim((string) $c['phone']),
            'email' => $this->email(),
        ];
    }

    /** The legal name on a document in the given language, falling back to the other language, then to the site title. */
    public static function documentName(array $seller, string $locale = 'ar'): string
    {
        $ar = trim((string) ($seller['name_ar'] ?? ''));
        $en = trim((string) ($seller['name_en'] ?? ''));
        $name = $locale === 'en' ? ($en ?: $ar) : ($ar ?: $en);

        if ($name !== '') {
            return $name;
        }

        $title = qalam_setting('general.site_title', config('app.name'));

        return is_array($title) ? (string) reset($title) : (string) $title;
    }

    /** One address line for documents, from a seller block (stored or current), in the given language. */
    public static function documentAddress(array $seller, string $locale = 'ar'): string
    {
        $parts = array_filter([
            trim(($seller['building'] ?? '').' '.($seller['street'] ?? '')),
            (string) ($seller['district'] ?? ''),
            trim(($seller['city'] ?? '').' '.($seller['postal'] ?? '')),
        ]);
        $line = implode($locale === 'ar' ? '، ' : ', ', $parts);

        if (($seller['additional'] ?? '') !== '') {
            $line .= ($line !== '' ? ' — ' : '').__('qalam-saudi-business::messages.additional_document', [], $locale).' '.$seller['additional'];
        }

        if (($seller['short_address'] ?? '') !== '') {
            $line .= ($line !== '' ? ' — ' : '').$seller['short_address'];
        }

        $country = trim((string) ($seller['country'] ?? ''));

        if ($country !== '' && strtoupper($country) !== 'SA') {
            $line .= ($line !== '' ? ($locale === 'ar' ? '، ' : ', ') : '').$country;
        }

        return $line;
    }

    public function mapUrl(): ?string
    {
        $url = trim((string) $this->config['map_url']);

        return filter_var($url, FILTER_VALIDATE_URL) && str_starts_with($url, 'https://') ? $url : null;
    }

    public function phone(): string
    {
        return preg_match('/^[0-9+\s\-()]{6,25}$/', (string) $this->config['phone']) ? trim((string) $this->config['phone']) : '';
    }

    public function email(): string
    {
        return filter_var($this->config['email'], FILTER_VALIDATE_EMAIL) ? (string) $this->config['email'] : '';
    }

    public function setting(string $key): mixed
    {
        return $this->config[$key] ?? null;
    }

    public function items(): array
    {
        $t = fn (string $key) => __('qalam-saudi-business::messages.'.$key);
        $saudi = $this->isSaudi();

        return array_filter([
            'legal_name' => $this->legalName() !== '' ? ['label' => $t('legal_name'), 'value' => $this->legalName(), 'ltr' => false] : null,
            'cr' => $this->cr() !== '' ? ['label' => $t($saudi ? 'cr' : 'registration_number'), 'value' => $this->cr(), 'ltr' => true] : null,
            'freelance' => $this->freelance() !== '' ? ['label' => $t('freelance'), 'value' => $this->freelance(), 'ltr' => true] : null,
            'vat' => $this->vat() !== '' ? ['label' => $t($saudi ? 'vat' : 'tax_id'), 'value' => $this->vat(), 'ltr' => true] : null,
            'address' => $this->addressLine() !== '' ? ['label' => $t('address'), 'value' => $this->addressLine(), 'ltr' => false, 'url' => $this->mapUrl()] : null,
            'short_address' => isset($this->address()['short_address']) ? ['label' => $t('short_address'), 'value' => $this->address()['short_address'], 'ltr' => true] : null,
            'phone' => $this->phone() !== '' ? ['label' => $t('phone'), 'value' => $this->phone(), 'ltr' => true, 'url' => 'tel:'.preg_replace('/[^0-9+]/', '', $this->phone())] : null,
            'email' => $this->email() !== '' ? ['label' => $t('email'), 'value' => $this->email(), 'ltr' => true, 'url' => 'mailto:'.$this->email()] : null,
        ]);
    }

    public function badges(): array
    {
        $t = fn (string $key) => __('qalam-saudi-business::messages.'.$key);
        $wanted = (array) $this->config['badge_items'];

        return array_values(array_filter([
            in_array('cr', $wanted, true) && $this->cr() !== '' ? ['key' => 'cr', 'title' => $t('badge_cr'), 'detail' => $this->cr(), 'url' => null] : null,
            in_array('freelance', $wanted, true) && $this->freelance() !== '' ? ['key' => 'freelance', 'title' => $t('badge_freelance'), 'detail' => $this->freelance(), 'url' => null] : null,
            in_array('vat', $wanted, true) && $this->vat() !== '' ? ['key' => 'vat', 'title' => $t($this->isSaudi() ? 'badge_vat' : 'badge_tax'), 'detail' => $this->vat(), 'url' => null] : null,
            in_array('sbc', $wanted, true) && $this->sbc() ? ['key' => 'sbc', 'title' => $t('badge_sbc'), 'detail' => $t('badge_sbc_detail'), 'url' => $this->sbc()] : null,
        ]));
    }

    public function schema(array $org): array
    {
        $address = $this->address();
        $name = $this->legalName();

        return array_filter(array_merge($org, [
            'legalName' => $name !== '' ? $name : null,
            'vatID' => $this->vat() ?: null,
            'taxID' => $this->vat() ?: null,
            'identifier' => $this->cr() !== '' ? ['@type' => 'PropertyValue', 'propertyID' => $this->isSaudi() ? 'CR' : 'RegistrationNumber', 'value' => $this->cr()] : ($org['identifier'] ?? null),
            'telephone' => $this->phone() ?: ($org['telephone'] ?? null),
            'email' => $this->email() ?: ($org['email'] ?? null),
            'address' => $address !== [] ? array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => implode(', ', array_filter([trim(($address['building_number'] ?? '').' '.($address['street'] ?? '')), $address['district'] ?? $address['line_2'] ?? ''])) ?: null,
                'addressRegion' => $address['state'] ?? null,
                'addressLocality' => $address['city'] ?? null,
                'postalCode' => $address['postal_code'] ?? null,
                'addressCountry' => $this->isSaudi() ? 'SA' : ($address['country'] ?? null),
            ]) : ($org['address'] ?? null),
        ]), fn ($v) => $v !== null && $v !== '');
    }
}
