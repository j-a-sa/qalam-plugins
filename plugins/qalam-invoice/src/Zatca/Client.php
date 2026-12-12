<?php

namespace QalamInvoice\Zatca;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class Client
{
    public const URLS = [
        'sandbox' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal',
        'simulation' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/simulation',
        'production' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/core',
    ];

    public function __construct(private string $environment) {}

    public function complianceCsid(string $csrPem, string $otp): array
    {
        return $this->send('POST', '/compliance', ['csr' => base64_encode($csrPem)], ['OTP' => $otp]);
    }

    public function complianceInvoice(array $auth, string $xml, string $hash, string $uuid): array
    {
        return $this->send('POST', '/compliance/invoices', self::body($xml, $hash, $uuid), [], $auth);
    }

    public function productionCsid(array $auth, string $requestId): array
    {
        return $this->send('POST', '/production/csids', ['compliance_request_id' => $requestId], [], $auth);
    }

    public function renewCsid(array $auth, string $csrPem, string $otp): array
    {
        return $this->send('PATCH', '/production/csids', ['csr' => base64_encode($csrPem)], ['OTP' => $otp], $auth);
    }

    public function clearance(array $auth, string $xml, string $hash, string $uuid): array
    {
        return $this->send('POST', '/invoices/clearance/single', self::body($xml, $hash, $uuid), ['Clearance-Status' => '1'], $auth);
    }

    public function reporting(array $auth, string $xml, string $hash, string $uuid): array
    {
        return $this->send('POST', '/invoices/reporting/single', self::body($xml, $hash, $uuid), ['Clearance-Status' => '0'], $auth);
    }

    public static function body(string $xml, string $hash, string $uuid): array
    {
        return ['invoiceHash' => $hash, 'uuid' => $uuid, 'invoice' => base64_encode($xml)];
    }

    private function send(string $method, string $path, array $payload, array $headers = [], ?array $auth = null): array
    {
        $request = Http::baseUrl(self::URLS[$this->environment] ?? self::URLS['sandbox'])
            ->acceptJson()
            ->asJson()
            ->timeout(45)
            ->connectTimeout(15)
            ->withHeaders(array_merge([
                'Accept-Language' => app()->getLocale() === 'ar' ? 'ar' : 'en',
                'Accept-Version' => 'V2',
            ], $headers));

        if ($auth !== null) {
            $request = $request->withBasicAuth($auth[0], $auth[1]);
        }

        try {
            $response = $request->send($method, $path, ['json' => $payload]);
        } catch (ConnectionException $e) {
            return ['status' => 0, 'json' => null, 'body' => $e->getMessage()];
        }

        return ['status' => $response->status(), 'json' => $response->json(), 'body' => mb_substr($response->body(), 0, 4000)];
    }
}
