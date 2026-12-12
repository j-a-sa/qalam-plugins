<?php

namespace QalamStore\Shipping;

use Illuminate\Http\Client\Response;

/**
 * SMSA Express e-commerce REST API (API key in the "apikey" header).
 *
 * Endpoints, from SMSA's official WordPress plugin "SMSA Shipping (official)":
 * POST /api/shipment/b2c/new, GET /api/shipment/b2c/query/{awb}, GET /api/track/single/{awb}.
 * The sandbox host is the one SMSA hands out with test keys. SMSA has no rate quote endpoint.
 */
class Smsa extends Carrier
{
    public const HOSTS = ['live' => 'https://ecomapis.smsaexpress.com', 'test' => 'https://ecomapis-sandbox.azurewebsites.net'];

    public const SERVICES = ['EDDL', 'EDDH'];

    public function id(): string
    {
        return 'smsa';
    }

    public function name(): string
    {
        return 'SMSA';
    }

    public function configured(): bool
    {
        return trim((string) ($this->config['smsa_api_key'] ?? '')) !== '';
    }

    protected function base(): string
    {
        return self::HOSTS[$this->testMode() ? 'test' : 'live'];
    }

    protected function request(int $timeout = self::TIMEOUT): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http($timeout)->withHeaders(['apikey' => (string) $this->config['smsa_api_key']]);
    }

    public function test(): void
    {
        $response = $this->send(fn () => $this->request()->get('/api/track/single/0000000000'));

        if (in_array($response->status(), [401, 403], true)) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_auth'));
        }

        if ($response->serverError()) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_unreachable'));
        }
    }

    /** The request body, in one place so field names are easy to correct against SMSA's own documentation. */
    public function payload(Parcel $parcel): array
    {
        $party = fn (array $p) => [
            'ContactName' => $p['name'],
            'ContactPhoneNumber' => $p['phone'],
            'Country' => $p['country'],
            'District' => $p['district'],
            'PostalCode' => $p['postal_code'],
            'City' => $p['city'],
            'AddressLine1' => Parcel::addressLine($p) ?: $p['city'],
            'AddressLine2' => '',
        ];
        $service = (string) ($this->config['smsa_service'] ?? 'EDDL');

        return [
            'ConsigneeAddress' => $party($parcel->consignee),
            'ShipperAddress' => $party($parcel->shipper),
            'OrderNumber' => $parcel->reference,
            'DeclaredValue' => round($parcel->value / 100, 2),
            'CODAmount' => round($parcel->cod / 100, 2),
            'Parcels' => 1,
            'ShipDate' => now('Asia/Riyadh')->format('Y-m-d\TH:i:s'),
            'ShipmentCurrency' => 'SAR',
            'SMSARetailID' => '0',
            'WaybillType' => 'PDF',
            'Weight' => $parcel->weight,
            'WeightUnit' => 'KG',
            'ContentDescription' => mb_substr($parcel->pieces.' pcs: '.$parcel->description, 0, 100),
            'VatPaid' => true,
            'DutyPaid' => true,
            'ServiceCode' => in_array($service, self::SERVICES, true) ? $service : 'EDDL',
        ];
    }

    public function create(Parcel $parcel): array
    {
        $response = $this->send(fn () => $this->request()->post('/api/shipment/b2c/new', $this->payload($parcel)));
        $this->fail($response);
        $awb = self::validAwb($response->json('sawb')) ?? self::validAwb($response->json('waybills.0.awb'));

        if ($awb === null) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_response'), true);
        }

        return ['awb' => $awb, 'label' => $awb];
    }

    public function label(string $awb, ?string $reference): string
    {
        $response = $this->send(fn () => $this->request()->get('/api/shipment/b2c/query/'.rawurlencode($awb)));
        $this->fail($response);
        $file = $response->json('waybills.0.awbFile');

        return $this->pdf(is_string($file) ? (base64_decode($file, true) ?: null) : null);
    }

    public function track(array $awbs): array
    {
        $results = [];

        foreach (array_slice($awbs, 0, 50) as $awb) {
            try {
                $response = $this->send(fn () => $this->request()->get('/api/track/single/'.rawurlencode($awb)));
            } catch (CarrierException) {
                continue;
            }

            if (! $response->successful() || ! is_array($response->json())) {
                continue;
            }

            $scans = array_values(array_filter((array) $response->json('Scans'), 'is_array'));
            usort($scans, fn (array $a, array $b) => strcmp((string) ($b['ScanDateTime'] ?? ''), (string) ($a['ScanDateTime'] ?? '')));
            $latest = $scans[0] ?? [];
            $type = strtoupper(self::cleanText($latest['ScanType'] ?? '', 20));
            $delivered = $response->json('isDelivered') === true || in_array($type, ['DL', 'POD'], true);
            $text = self::cleanText($latest['ScanDescription'] ?? '');

            $results[$awb] = ['status' => $delivered ? 'delivered' : ($scans === [] ? 'created' : 'in_transit'), 'text' => $text];
        }

        return $results;
    }

    public function trackingUrl(string $awb): string
    {
        return 'https://smsaexpress.com/trackingdetails?tracknumbers='.rawurlencode($awb);
    }

    private function fail(Response $response): void
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_auth'));
        }

        if ($response->successful() && is_array($response->json())) {
            return;
        }

        if ($response->successful() || $response->serverError()) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_status', ['status' => $response->status()]), true);
        }

        $errors = $response->json('errors');
        $messages = [];

        if (is_array($errors)) {
            array_walk_recursive($errors, function ($message) use (&$messages) {
                $messages[] = self::cleanText($message, 150);
            });
        }

        $message = implode(' ', array_filter($messages)) ?: self::cleanText($response->json('message') ?? $response->json('title') ?? '', 200);

        throw CarrierException::from($this->name(), $message !== '' ? $message : __('qalam-store::shipping.error_status', ['status' => $response->status()]));
    }
}
