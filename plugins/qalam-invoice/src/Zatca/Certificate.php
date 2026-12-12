<?php

namespace QalamInvoice\Zatca;

use InvalidArgumentException;

final class Certificate
{
    private const OIDS = [
        '2.5.4.3' => 'CN',
        '2.5.4.6' => 'C',
        '2.5.4.7' => 'L',
        '2.5.4.8' => 'ST',
        '2.5.4.10' => 'O',
        '2.5.4.11' => 'OU',
        '0.9.2342.19200300.100.1.25' => 'DC',
    ];

    private string $der;

    private array $parts;

    public function __construct(private string $raw)
    {
        $this->raw = preg_replace('/-----[A-Z ]+-----|\s+/', '', $raw) ?? '';
        $der = base64_decode($this->raw, true);

        if ($der === false || $der === '') {
            throw new InvalidArgumentException('Invalid certificate.');
        }

        $this->der = $der;
        $this->parts = $this->split();

        if (openssl_x509_read($this->pem()) === false) {
            throw new InvalidArgumentException('Invalid certificate.');
        }
    }

    public static function fromToken(string $binarySecurityToken): self
    {
        $decoded = base64_decode(trim($binarySecurityToken), true);

        return new self($decoded !== false && str_starts_with($decoded, 'MI') ? $decoded : $binarySecurityToken);
    }

    public function raw(): string
    {
        return $this->raw;
    }

    public function token(): string
    {
        return base64_encode($this->raw);
    }

    public function pem(): string
    {
        return "-----BEGIN CERTIFICATE-----\n".chunk_split($this->raw, 64, "\n")."-----END CERTIFICATE-----\n";
    }

    public function hash(): string
    {
        return base64_encode(hash('sha256', $this->raw));
    }

    public function issuer(): string
    {
        $names = [];
        [$tag, $start, $length] = Der::read($this->parts['issuer'], 0);

        foreach (Der::children($this->parts['issuer'], $start, $length) as $set) {
            foreach (Der::children($this->parts['issuer'], $set[1], $set[2]) as $pair) {
                $items = Der::children($this->parts['issuer'], $pair[1], $pair[2]);
                $oid = Der::oid(substr($this->parts['issuer'], $items[0][1], $items[0][2]));
                $value = substr($this->parts['issuer'], $items[1][1], $items[1][2]);
                $names[] = (self::OIDS[$oid] ?? $oid).'='.$value;
            }
        }

        return implode(', ', array_reverse($names));
    }

    public function serial(): string
    {
        return Der::decimal(ltrim($this->parts['serial'], "\0") ?: "\0");
    }

    public function publicKey(): string
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_public($this->pem()));

        return base64_decode(preg_replace('/-----[A-Z ]+-----|\s+/', '', (string) ($details['key'] ?? '')) ?? '');
    }

    public function signature(): string
    {
        return substr($this->parts['signature'], 1);
    }

    public function expiresAt(): ?int
    {
        $info = openssl_x509_parse($this->pem());

        return isset($info['validTo_time_t']) ? (int) $info['validTo_time_t'] : null;
    }

    public function subject(): array
    {
        $info = openssl_x509_parse($this->pem());

        return (array) ($info['subject'] ?? []);
    }

    public function matches(string $privateKeyPem): bool
    {
        $key = openssl_pkey_get_private($privateKeyPem);

        return $key !== false && openssl_x509_check_private_key($this->pem(), $key);
    }

    private function split(): array
    {
        [, $start, $length] = Der::read($this->der, 0);
        $top = Der::children($this->der, $start, $length);

        if (count($top) < 3) {
            throw new InvalidArgumentException('Invalid certificate.');
        }

        $tbs = Der::children($this->der, $top[0][1], $top[0][2]);
        $offset = ($tbs[0][0] ?? null) === 0xA0 ? 1 : 0;
        $serial = $tbs[$offset];
        $issuer = $tbs[$offset + 2];

        return [
            'serial' => substr($this->der, $serial[1], $serial[2]),
            'issuer' => substr($this->der, $issuer[3], $issuer[4]),
            'signature' => substr($this->der, $top[2][1], $top[2][2]),
        ];
    }
}
