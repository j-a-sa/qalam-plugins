<?php

namespace QalamInvoice\Zatca;

use RuntimeException;

final class Csr
{
    public const TEMPLATES = [
        'sandbox' => 'TSTZATCA-Code-Signing',
        'simulation' => 'PREZATCA-Code-Signing',
        'production' => 'ZATCA-Code-Signing',
    ];

    public static function generate(array $f, string $environment): array
    {
        $template = self::TEMPLATES[$environment] ?? self::TEMPLATES['sandbox'];
        $config = "[req]\nprompt = no\nutf8 = yes\ndistinguished_name = req_dn\nreq_extensions = v3_req\n\n[req_dn]\n\n[v3_req]\n"
            ."1.3.6.1.4.1.311.20.2 = ASN1:UTF8String:{$template}\n"
            ."subjectAltName = dirName:dir_sect\n\n[dir_sect]\n"
            .'SN = '.self::value($f['serial'])."\n"
            .'UID = '.self::value($f['vat'])."\n"
            .'title = '.self::value($f['invoice_type'])."\n"
            .'registeredAddress = '.self::value($f['location'])."\n"
            .'businessCategory = '.self::value($f['industry'])."\n";

        $file = tempnam(sys_get_temp_dir(), 'qi-csr-');

        if ($file === false || file_put_contents($file, $config) === false) {
            throw new RuntimeException('Cannot write the OpenSSL configuration.');
        }

        try {
            $options = [
                'config' => $file,
                'digest_alg' => 'sha256',
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => 'secp256k1',
                'req_extensions' => 'v3_req',
            ];

            $key = openssl_pkey_new($options);

            if ($key === false) {
                throw new RuntimeException('Key generation failed: '.self::errors());
            }

            $csr = openssl_csr_new([
                'C' => $f['country'] ?? 'SA',
                'OU' => $f['org_unit'],
                'O' => $f['org_name'],
                'CN' => $f['common_name'],
            ], $key, $options);

            if ($csr === false || ! openssl_csr_export($csr, $csrPem) || ! openssl_pkey_export($key, $keyPem, null, ['config' => $file])) {
                throw new RuntimeException('CSR generation failed: '.self::errors());
            }

            return ['key' => $keyPem, 'csr' => $csrPem];
        } finally {
            @unlink($file);
        }
    }

    public static function serial(string $solution, string $model, string $uuid): string
    {
        return '1-'.$solution.'|2-'.$model.'|3-'.$uuid;
    }

    public static function invalid(string $value): bool
    {
        return (bool) preg_match('/[!@#$%&*_<=]/', $value);
    }

    private static function value(string $value): string
    {
        $value = trim(str_replace(["\r", "\n"], ' ', $value));

        return preg_match('/[\\\\"#;=]/', $value) ? '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"' : $value;
    }

    private static function errors(): string
    {
        $errors = [];

        while ($message = openssl_error_string()) {
            $errors[] = $message;
        }

        return implode('; ', $errors);
    }
}
