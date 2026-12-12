<?php

namespace QalamInvoice;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use QalamInvoice\Models\Egs;
use QalamInvoice\Models\Submission;
use QalamInvoice\Support\Calculator;
use QalamInvoice\Support\Seller;
use QalamInvoice\Zatca\Certificate;
use QalamInvoice\Zatca\Client;
use QalamInvoice\Zatca\Csr;
use QalamInvoice\Zatca\Signer;
use QalamInvoice\Zatca\Xml;
use RuntimeException;

final class Onboarding
{
    public const SOLUTION = 'Qalam';

    public static function fields(array $config, array $seller, string $serial): array
    {
        $vat = $seller['vat'];

        return [
            'common_name' => trim((string) $config['egs_common_name']) ?: 'Qalam-'.substr($serial, 0, 8),
            'org_unit' => trim((string) $config['egs_org_unit']) ?: ($seller['city'] ?: 'Main Branch'),
            'org_name' => Seller::legalName($seller),
            'country' => 'SA',
            'serial' => Csr::serial(self::SOLUTION, self::version(), $serial),
            'vat' => $vat,
            'invoice_type' => Config::invoiceTypes(),
            'location' => trim((string) $config['egs_location']) ?: ($seller['short_address'] ?: $seller['city']),
            'industry' => trim((string) $config['egs_industry']) ?: 'Services',
        ];
    }

    public static function problems(array $config, array $seller): array
    {
        $e = [];

        $missing = Seller::missing('phase2', $seller);

        if ($missing !== []) {
            $e[] = 'err_business:'.implode(',', $missing);
        }

        if ($seller['vat'] !== '' && $seller['vat'][10] === '1' && strlen(trim((string) $config['egs_org_unit'])) !== 10) {
            $e[] = 'err_group_tin';
        }

        $fields = self::fields($config, $seller, '00000000-0000-0000-0000-000000000000');

        foreach (['common_name', 'org_unit', 'org_name', 'location', 'industry'] as $key) {
            if (Csr::invalid($fields[$key])) {
                $e[] = 'err_csr_chars';
                break;
            }
        }

        return $e;
    }

    public static function run(string $otp): array
    {
        $config = Config::get();
        $seller = Seller::current();
        $problems = self::problems($config, $seller);

        if ($problems !== []) {
            throw new IssueException($problems);
        }

        $environment = Config::environment();
        $egs = Egs::for($environment) ?? new Egs(['environment' => $environment, 'serial' => (string) Str::uuid(), 'icv' => 0]);
        $fresh = ! $egs->exists || blank($egs->production_token);
        $generated = Csr::generate(self::fields($config, $seller, (string) $egs->serial), $environment);
        $client = new Client($environment);

        $compliance = $client->complianceCsid($generated['csr'], trim($otp));
        Submission::log(null, $egs->id, 'compliance_csid', $compliance['status'] ?: null, $compliance['json']['dispositionMessage'] ?? null, self::redact($compliance['json'] ?? $compliance['body']));

        if ($compliance['status'] !== 200 || empty($compliance['json']['binarySecurityToken'])) {
            throw new RuntimeException(self::error($compliance));
        }

        $pending = [
            'invoice_types' => Config::invoiceTypes(),
            'private_key' => $generated['key'],
            'csr' => $generated['csr'],
            'compliance_token' => $compliance['json']['binarySecurityToken'],
            'compliance_secret' => $compliance['json']['secret'],
            'compliance_request_id' => (string) $compliance['json']['requestID'],
        ];

        if ($fresh) {
            $egs->forceFill($pending)->save();
        }

        $candidate = $fresh ? $egs : (clone $egs)->forceFill($pending);
        $checks = self::checks($candidate, $client, $seller);

        if ($fresh) {
            $egs->forceFill(['checks' => $checks])->save();
        }

        foreach ($checks as $check) {
            if (! $check['passed']) {
                throw new RuntimeException(__('qalam-invoice::messages.compliance_failed', ['type' => __('qalam-invoice::messages.sample_'.$check['type'])]).' '.$check['message']);
            }
        }

        $production = $client->productionCsid([(string) $candidate->compliance_token, (string) $candidate->compliance_secret], (string) $candidate->compliance_request_id);
        Submission::log(null, $egs->id, 'production_csid', $production['status'] ?: null, $production['json']['dispositionMessage'] ?? null, self::redact($production['json'] ?? $production['body']));

        if ($production['status'] !== 200 || empty($production['json']['binarySecurityToken'])) {
            throw new RuntimeException(self::error($production));
        }

        $certificate = Certificate::fromToken($production['json']['binarySecurityToken']);
        $egs->forceFill($pending + [
            'checks' => $checks,
            'production_token' => $production['json']['binarySecurityToken'],
            'production_secret' => $production['json']['secret'],
            'expires_at' => $certificate->expiresAt() ? Carbon::createFromTimestamp($certificate->expiresAt()) : null,
            'onboarded_at' => now(),
            'icv' => $fresh ? 0 : $egs->icv,
            'last_hash' => $fresh ? null : $egs->last_hash,
        ])->save();

        return $checks;
    }

    public static function renew(string $otp): void
    {
        $config = Config::get();
        $seller = Seller::current();
        $environment = Config::environment();
        $egs = Egs::for($environment);

        if (! $egs || blank($egs->production_token)) {
            throw new IssueException(['err_egs']);
        }

        $generated = Csr::generate(self::fields($config, $seller, (string) $egs->serial), $environment);
        $client = new Client($environment);
        $response = $client->renewCsid([(string) $egs->production_token, (string) $egs->production_secret], $generated['csr'], trim($otp));
        Submission::log(null, $egs->id, 'renew_csid', $response['status'] ?: null, $response['json']['dispositionMessage'] ?? null, self::redact($response['json'] ?? $response['body']));

        if ($response['status'] !== 200 || empty($response['json']['binarySecurityToken'])) {
            throw new RuntimeException(self::error($response));
        }

        $certificate = Certificate::fromToken($response['json']['binarySecurityToken']);
        $egs->forceFill([
            'private_key' => $generated['key'],
            'csr' => $generated['csr'],
            'production_token' => $response['json']['binarySecurityToken'],
            'production_secret' => $response['json']['secret'],
            'expires_at' => $certificate->expiresAt() ? Carbon::createFromTimestamp($certificate->expiresAt()) : null,
        ])->save();
    }

    public static function checks(Egs $egs, Client $client, array $seller): array
    {
        $certificate = $egs->complianceCertificate() ?? throw new RuntimeException('Invalid compliance certificate.');
        $types = Validator::scopesFor((string) $egs->invoice_types);
        $pih = Xml::INITIAL_PIH;
        $icv = 0;
        $results = [];
        $now = Carbon::now(Issuer::TIMEZONE);

        foreach ($types as $scope) {
            foreach (['invoice', 'credit', 'debit'] as $kind) {
                $icv++;
                $payload = self::sample($scope, $kind, $seller, $icv, $pih, $now);
                $signed = Signer::sign(Xml::build($payload), $certificate, (string) $egs->private_key, Issuer::qrFields($payload, $seller), $scope === 'simplified');
                $pih = $signed['hash'];
                $response = $client->complianceInvoice([(string) $egs->compliance_token, (string) $egs->compliance_secret], $signed['xml'], $signed['hash'], $payload['uuid']);
                $json = is_array($response['json']) ? $response['json'] : [];
                $status = $json['clearanceStatus'] ?? $json['reportingStatus'] ?? null;
                $passed = in_array($response['status'], [200, 202], true) && in_array($status, ['CLEARED', 'REPORTED'], true);
                $messages = Submitter::messages($json, $response['body'] ?? '');
                Submission::log(null, $egs->id, 'compliance_'.$scope.'_'.$kind, $response['status'] ?: null, $status, $json ?: ($response['body'] ?? ''));

                $results[] = [
                    'type' => $scope.'_'.$kind,
                    'passed' => $passed,
                    'status' => $status ?? (string) $response['status'],
                    'message' => implode(' | ', array_map(fn ($m) => trim($m['code'].' '.$m['message']), array_filter($messages, fn ($m) => $m['type'] === 'ERROR' || ! $passed))),
                    'warnings' => count(array_filter($messages, fn ($m) => $m['type'] === 'WARNING')),
                ];
            }
        }

        return $results;
    }

    public static function sample(string $scope, string $kind, array $seller, int $icv, string $pih, Carbon $now): array
    {
        $calc = Calculator::document([['quantity' => 1, 'unit_price' => '100', 'discount_percent' => 0, 'tax_category' => 'S']], 15, false);
        $line = $calc['lines'][0];

        return [
            'scope' => $scope,
            'kind' => $kind,
            'number' => 'QALAM-CHECK-'.$icv,
            'uuid' => (string) Str::uuid(),
            'icv' => $icv,
            'pih' => $pih,
            'issue_date' => $now->toDateString(),
            'issue_time' => $now->format('H:i:s'),
            'billing_reference' => 'QALAM-CHECK-1',
            'reason' => 'Compliance check',
            'supply_date' => $scope === 'standard' ? $now->toDateString() : null,
            'supply_end_date' => null,
            'payment_means' => '10',
            'seller' => [
                'name' => Seller::legalName($seller),
                'vat' => $seller['vat'],
                'id_scheme' => $seller['id_scheme'],
                'id' => $seller['id'] ?: '1010010000',
                'street' => $seller['street'] ?: 'King Fahd Road',
                'building' => preg_match('/^\d{4}$/', $seller['building']) ? $seller['building'] : '1234',
                'additional' => $seller['additional'],
                'district' => $seller['district'] ?: 'Al Olaya',
                'city' => $seller['city'] ?: 'Riyadh',
                'postal' => preg_match('/^\d{5}$/', $seller['postal']) ? $seller['postal'] : '12211',
                'country' => 'SA',
            ],
            'buyer' => $scope === 'standard' ? [
                'name' => 'Compliance Buyer',
                'vat' => '399999999800003',
                'street' => 'Prince Sultan',
                'building' => '2322',
                'district' => 'Al Murabba',
                'city' => 'Riyadh',
                'postal' => '23333',
                'country' => 'SA',
            ] : [],
            'lines' => [$line + ['name' => 'Compliance check item', 'unit_code' => 'PCE']],
            'subtotals' => array_map(fn ($s) => $s + ['exemption_reason' => null], $calc['subtotals']),
            'totals' => ['subtotal' => $calc['subtotal'], 'vat' => $calc['vat'], 'total' => $calc['total']],
        ];
    }

    public static function version(): string
    {
        $file = dirname(__DIR__).'/plugin.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

        return (string) ($data['version'] ?? '1.0');
    }

    private static function error(array $response): string
    {
        $json = is_array($response['json']) ? $response['json'] : [];
        $messages = Submitter::messages($json, $response['body'] ?? '');
        $text = implode(' | ', array_map(fn ($m) => trim($m['code'].' '.$m['message']), $messages));

        if ($text === '' && $response['status'] === 0) {
            $text = __('qalam-invoice::messages.network_error');
        }

        return 'HTTP '.$response['status'].($text !== '' ? ': '.$text : '');
    }

    private static function redact(mixed $data): mixed
    {
        if (is_array($data)) {
            unset($data['secret']);

            if (isset($data['binarySecurityToken'])) {
                $data['binarySecurityToken'] = substr((string) $data['binarySecurityToken'], 0, 24).'…';
            }
        }

        return $data;
    }
}
