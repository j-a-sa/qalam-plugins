<?php

namespace QalamStore\Shipping;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Aramex ShippingAPI.V2 JSON services (field names from the official WSDL/XSD on ws.aramex.net):
 * Shipping/Service_1_0.svc/json/CreateShipments and PrintLabel, Tracking/Service_1_0.svc/json/TrackShipments,
 * RateCalculator/Service_1_0.svc/json/CalculateRate. The test host is ws.dev.aramex.net with the same paths.
 */
class Aramex extends Carrier
{
    public const HOSTS = ['live' => 'https://ws.aramex.net', 'test' => 'https://ws.dev.aramex.net'];

    public const PATHS = [
        'create' => '/ShippingAPI.V2/Shipping/Service_1_0.svc/json/CreateShipments',
        'label' => '/ShippingAPI.V2/Shipping/Service_1_0.svc/json/PrintLabel',
        'track' => '/ShippingAPI.V2/Tracking/Service_1_0.svc/json/TrackShipments',
        'rate' => '/ShippingAPI.V2/RateCalculator/Service_1_0.svc/json/CalculateRate',
    ];

    public const PRODUCT_TYPES = ['ONP', 'PEC', 'PEX', 'SMP', 'EMD'];

    public const DELIVERED = ['SH005', 'SH006'];

    public const LABEL_REPORT = 9201;

    public function id(): string
    {
        return 'aramex';
    }

    public function name(): string
    {
        return 'Aramex';
    }

    public function configured(): bool
    {
        foreach (['aramex_username', 'aramex_password', 'aramex_account_number', 'aramex_account_pin', 'aramex_account_entity', 'aramex_account_country'] as $key) {
            if (trim((string) ($this->config[$key] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    public function supportsRates(): bool
    {
        return true;
    }

    protected function base(): string
    {
        return self::HOSTS[$this->testMode() ? 'test' : 'live'];
    }

    public function clientInfo(): array
    {
        return [
            'UserName' => (string) $this->config['aramex_username'],
            'Password' => (string) $this->config['aramex_password'],
            'Version' => 'v1.0',
            'AccountNumber' => (string) $this->config['aramex_account_number'],
            'AccountPin' => (string) $this->config['aramex_account_pin'],
            'AccountEntity' => strtoupper((string) $this->config['aramex_account_entity']),
            'AccountCountryCode' => strtoupper((string) $this->config['aramex_account_country']),
            'Source' => 24,
        ];
    }

    private function productType(): string
    {
        $type = (string) ($this->config['aramex_product_type'] ?? 'ONP');

        return in_array($type, self::PRODUCT_TYPES, true) ? $type : 'ONP';
    }

    private function call(string $operation, array $body, int $timeout = self::TIMEOUT): array
    {
        $response = $this->send(fn () => $this->http($timeout)->post(self::PATHS[$operation], ['ClientInfo' => $this->clientInfo(), 'Transaction' => ['Reference1' => '']] + $body));

        return $this->checked($response);
    }

    public function test(): void
    {
        $shipper = Config::shipper($this->config);
        $this->call('rate', $this->ratePayload($shipper['city'] ?: 'Riyadh', 1, 1));
    }

    public function party(array $p, string $reference, bool $shipper): array
    {
        return [
            'Reference1' => $reference,
            'AccountNumber' => $shipper ? (string) $this->config['aramex_account_number'] : '',
            'PartyAddress' => [
                'Line1' => Parcel::addressLine($p) ?: $p['city'],
                'Line2' => '',
                'Line3' => '',
                'City' => $p['city'],
                'StateOrProvinceCode' => '',
                'PostCode' => $p['postal_code'],
                'CountryCode' => $p['country'],
                'BuildingNumber' => $p['building'],
            ],
            'Contact' => [
                'PersonName' => $p['name'],
                'CompanyName' => $p['name'],
                'PhoneNumber1' => $p['phone'],
                'CellPhone' => $p['phone'],
                'EmailAddress' => $p['email'],
            ],
        ];
    }

    /** The request body, in one place so field names are easy to correct against the Aramex manual. */
    public function payload(Parcel $parcel): array
    {
        $details = [
            'ActualWeight' => ['Unit' => 'KG', 'Value' => $parcel->weight],
            'NumberOfPieces' => $parcel->pieces,
            'ProductGroup' => 'DOM',
            'ProductType' => $this->productType(),
            'PaymentType' => 'P',
            'PaymentOptions' => '',
            'Services' => $parcel->cod > 0 ? 'CODS' : '',
            'DescriptionOfGoods' => $parcel->description,
            'GoodsOriginCountry' => 'SA',
        ];

        if ($parcel->cod > 0) {
            $details['CashOnDeliveryAmount'] = ['CurrencyCode' => 'SAR', 'Value' => round($parcel->cod / 100, 2)];
        }

        return [
            'Shipments' => [[
                'Reference1' => $parcel->reference,
                'Shipper' => $this->party($parcel->shipper, $parcel->reference, true),
                'Consignee' => $this->party($parcel->consignee, $parcel->reference, false),
                'ShippingDateTime' => '/Date('.(now()->getTimestamp() * 1000).')/',
                'Details' => $details,
            ]],
            'LabelInfo' => ['ReportID' => self::LABEL_REPORT, 'ReportType' => 'URL'],
        ];
    }

    public function create(Parcel $parcel): array
    {
        $data = $this->call('create', $this->payload($parcel));
        $shipment = $data['Shipments'][0] ?? null;

        if (! is_array($shipment)) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_response'), true);
        }

        if (($shipment['HasErrors'] ?? false) === true) {
            throw CarrierException::from($this->name(), $this->notifications($shipment['Notifications'] ?? []));
        }

        $awb = self::validAwb($shipment['ID'] ?? null);

        if ($awb === null) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_response'), true);
        }

        return ['awb' => $awb, 'label' => self::labelUrl($shipment['ShipmentLabel']['LabelURL'] ?? null)];
    }

    public function label(string $awb, ?string $reference): string
    {
        $data = $this->call('label', [
            'ShipmentNumber' => $awb,
            'ProductGroup' => 'DOM',
            'OriginEntity' => strtoupper((string) $this->config['aramex_account_entity']),
            'LabelInfo' => ['ReportID' => self::LABEL_REPORT, 'ReportType' => 'URL'],
        ]);
        $contents = $data['ShipmentLabel']['LabelFileContents'] ?? null;

        if (is_string($contents) && $contents !== '') {
            return $this->pdf(base64_decode($contents, true) ?: null);
        }

        if (is_array($contents) && $contents !== [] && count($contents) <= 5 * 1024 * 1024) {
            return $this->pdf(pack('C*', ...array_map('intval', $contents)));
        }

        $url = self::labelUrl($data['ShipmentLabel']['LabelURL'] ?? null) ?? self::labelUrl($reference);

        if ($url === null) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_label'));
        }

        $file = $this->send(fn () => Http::timeout(self::TIMEOUT)->connectTimeout(5)->withoutRedirecting()->get($url));

        return $this->pdf($file->successful() ? $file->body() : null);
    }

    public function track(array $awbs): array
    {
        $results = [];

        foreach (array_chunk(array_values($awbs), 50) as $chunk) {
            try {
                $data = $this->call('track', ['Shipments' => $chunk, 'GetLastTrackingUpdateOnly' => true]);
            } catch (CarrierException) {
                continue;
            }

            foreach ((array) ($data['TrackingResults'] ?? []) as $result) {
                $awb = is_array($result) ? self::validAwb($result['Key'] ?? null) : null;
                $updates = $awb !== null && in_array($awb, $chunk, true) ? array_values(array_filter((array) ($result['Value'] ?? []), 'is_array')) : [];

                if ($updates === []) {
                    continue;
                }

                $latest = $updates[0];
                $code = strtoupper(self::cleanText($latest['UpdateCode'] ?? '', 20));
                $results[$awb] = ['status' => in_array($code, self::DELIVERED, true) ? 'delivered' : 'in_transit', 'text' => self::cleanText($latest['UpdateDescription'] ?? '')];
            }
        }

        return $results;
    }

    private function ratePayload(string $city, float $kilos, int $pieces): array
    {
        $shipper = Config::shipper($this->config);

        return [
            'OriginAddress' => ['City' => $shipper['city'], 'CountryCode' => 'SA', 'PostCode' => $shipper['postal_code']],
            'DestinationAddress' => ['City' => $city, 'CountryCode' => 'SA'],
            'ShipmentDetails' => [
                'ActualWeight' => ['Unit' => 'KG', 'Value' => $kilos],
                'ChargeableWeight' => ['Unit' => 'KG', 'Value' => $kilos],
                'NumberOfPieces' => max(1, $pieces),
                'ProductGroup' => 'DOM',
                'ProductType' => $this->productType(),
                'PaymentType' => 'P',
            ],
            'PreferredCurrencyCode' => 'SAR',
        ];
    }

    public function rate(string $city, float $kilos, int $pieces): ?int
    {
        $data = $this->call('rate', $this->ratePayload($city, $kilos, $pieces), self::RATE_TIMEOUT);
        $amount = $data['TotalAmount'] ?? null;

        if (! is_array($amount) || strtoupper((string) ($amount['CurrencyCode'] ?? '')) !== 'SAR' || ! is_numeric($amount['Value'] ?? null)) {
            return null;
        }

        $halalas = (int) round(((float) $amount['Value']) * 100);

        return $halalas > 0 && $halalas <= 1_000_000 ? $halalas : null;
    }

    public function trackingUrl(string $awb): string
    {
        return 'https://www.aramex.com/track/results?ShipmentNumber='.rawurlencode($awb);
    }

    /** A label link Aramex gave, only when it is https on an Aramex host. */
    public static function labelUrl(mixed $url): ?string
    {
        if (! is_string($url) || strlen($url) > 500 || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        return ($parts['scheme'] ?? '') === 'https' && ($host === 'aramex.net' || str_ends_with($host, '.aramex.net') || $host === 'aramex.com' || str_ends_with($host, '.aramex.com')) ? $url : null;
    }

    private function checked(Response $response): array
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_auth'));
        }

        $data = $response->json();

        if (! is_array($data) || ($response->serverError() && ($data['HasErrors'] ?? null) !== true)) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_status', ['status' => $response->status()]), true);
        }

        if (($data['HasErrors'] ?? false) === true || ! $response->successful()) {
            $message = $this->notifications($data['Notifications'] ?? []);

            if ($message === '' && is_array($data['Shipments'] ?? null)) {
                $message = implode(' ', array_map(fn ($s) => is_array($s) ? $this->notifications($s['Notifications'] ?? []) : '', $data['Shipments']));
            }

            throw CarrierException::from($this->name(), $message !== '' ? $message : __('qalam-store::shipping.error_status', ['status' => $response->status()]));
        }

        return $data;
    }

    private function notifications(mixed $notifications): string
    {
        return implode(' ', array_filter(array_map(
            fn ($n) => is_array($n) ? trim(self::cleanText($n['Code'] ?? '', 20).' '.self::cleanText($n['Message'] ?? '', 200)) : '',
            array_slice((array) $notifications, 0, 5),
        )));
    }
}
