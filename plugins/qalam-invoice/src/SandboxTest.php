<?php

namespace QalamInvoice;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use QalamInvoice\Zatca\Certificate;
use QalamInvoice\Zatca\Client;
use QalamInvoice\Zatca\Csr;
use QalamInvoice\Zatca\Signer;
use QalamInvoice\Zatca\Xml;

final class SandboxTest
{
    public const SELLER = [
        'name_ar' => 'شركة توريد التكنولوجيا بأقصى سرعة المحدودة',
        'name_en' => 'Maximum Speed Tech Supply LTD',
        'site' => '',
        'vat' => '399999999900003',
        'cr' => '1010010000',
        'id_scheme' => 'CRN',
        'id' => '1010010000',
        'street' => 'Prince Sultan',
        'building' => '2322',
        'additional' => '',
        'district' => 'Al-Murabba',
        'city' => 'Riyadh',
        'postal' => '23333',
        'short_address' => 'RRRD2929',
        'country' => 'SA',
        'phone' => '',
        'email' => '',
    ];

    public static function run(string $otp, callable $line): bool
    {
        $client = new Client('sandbox');
        $seller = self::SELLER;
        $generated = Csr::generate([
            'common_name' => 'TST-886431145-399999999900003',
            'org_unit' => 'Riyadh Branch',
            'org_name' => $seller['name_en'],
            'country' => 'SA',
            'serial' => Csr::serial(Onboarding::SOLUTION, Onboarding::version(), (string) Str::uuid()),
            'vat' => $seller['vat'],
            'invoice_type' => '1100',
            'location' => $seller['short_address'],
            'industry' => 'Supply activities',
        ], 'sandbox');

        $compliance = $client->complianceCsid($generated['csr'], $otp);
        $ok = $compliance['status'] === 200 && ! empty($compliance['json']['binarySecurityToken']);
        $line('compliance CSID', $ok, 'HTTP '.$compliance['status']);

        if (! $ok) {
            $line('response', false, (string) ($compliance['body'] ?? ''));

            return false;
        }

        $auth = [(string) $compliance['json']['binarySecurityToken'], (string) $compliance['json']['secret']];
        $certificate = Certificate::fromToken($auth[0]);
        $now = Carbon::now(Issuer::TIMEZONE);
        $pih = Xml::INITIAL_PIH;
        $icv = 0;
        $all = true;

        foreach (['standard', 'simplified'] as $scope) {
            foreach (['invoice', 'credit', 'debit'] as $kind) {
                $icv++;
                $payload = Onboarding::sample($scope, $kind, $seller, $icv, $pih, $now);
                $signed = Signer::sign(Xml::build($payload), $certificate, $generated['key'], Issuer::qrFields($payload, $seller), $scope === 'simplified');
                $pih = $signed['hash'];
                $response = $client->complianceInvoice($auth, $signed['xml'], $signed['hash'], $payload['uuid']);
                $json = is_array($response['json']) ? $response['json'] : [];
                $status = $json['clearanceStatus'] ?? $json['reportingStatus'] ?? '';
                $passed = in_array($response['status'], [200, 202], true) && in_array($status, ['CLEARED', 'REPORTED'], true);
                $all = $all && $passed;
                $messages = array_map(fn ($m) => $m['type'].' '.$m['code'].' '.$m['message'], Submitter::messages($json, $response['body'] ?? ''));
                $line($scope.' '.$kind, $passed, 'HTTP '.$response['status'].' '.$status.($messages !== [] ? ' — '.implode(' | ', $messages) : ''));
            }
        }

        if (! $all) {
            return false;
        }

        $production = $client->productionCsid($auth, (string) $compliance['json']['requestID']);
        $ok = $production['status'] === 200 && ! empty($production['json']['binarySecurityToken']);
        $line('production CSID', $ok, 'HTTP '.$production['status']);

        return $ok;
    }
}
