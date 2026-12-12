<?php

namespace QalamInvoice\Zatca;

use DOMDocument;
use DOMXPath;
use RuntimeException;

final class Signer
{
    private const NS = [
        'ext' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2',
        'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
        'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
        'ds' => 'http://www.w3.org/2000/09/xmldsig#',
        'xades' => 'http://uri.etsi.org/01903/v1.3.2#',
    ];

    public static function sign(string $xml, Certificate $certificate, string $privateKeyPem, array $qr, bool $simplified, ?string $signingTime = null): array
    {
        if (substr_count($xml, Xml::EXTENSIONS) !== 1 || substr_count($xml, Xml::QR) !== 1) {
            throw new RuntimeException('Unexpected signature placeholders in the invoice XML.');
        }

        $hash = self::hash($xml);
        $key = openssl_pkey_get_private($privateKeyPem);

        if ($key === false || ! openssl_sign(base64_decode($hash), $raw, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing failed.');
        }

        $signature = base64_encode($raw);
        $tags = [
            1 => $qr['seller'],
            2 => $qr['vat'],
            3 => $qr['timestamp'],
            4 => $qr['total'],
            5 => $qr['vat_total'],
            6 => $hash,
            7 => $signature,
            8 => $certificate->publicKey(),
        ];

        if ($simplified) {
            $tags[9] = $certificate->signature();
        }

        $code = Tlv::encode($tags);
        $signed = strtr($xml, [
            Xml::EXTENSIONS => self::extension($certificate, $hash, $signature, $signingTime ?? gmdate('Y-m-d\TH:i:s')),
            Xml::QR => $code,
        ]);

        return ['xml' => $signed, 'hash' => $hash, 'signature' => $signature, 'qr' => $code];
    }

    public static function hash(string $xml): string
    {
        $doc = self::load($xml);
        $xpath = self::xpath($doc);

        foreach (['/*/ext:UBLExtensions', '/*/cac:Signature', "/*/cac:AdditionalDocumentReference[cbc:ID='QR']"] as $query) {
            foreach (iterator_to_array($xpath->query($query)) as $node) {
                $node->parentNode->removeChild($node);
            }
        }

        return base64_encode(hash('sha256', $doc->documentElement->C14N(false, false), true));
    }

    public static function signedPropertiesHash(string $signingTime, string $certHash, string $issuer, string $serial): string
    {
        return base64_encode(hash('sha256', self::signedProperties($signingTime, $certHash, $issuer, $serial, true)));
    }

    public static function verify(string $xml): array
    {
        $doc = self::load($xml);
        $xpath = self::xpath($doc);
        $value = fn (string $q) => trim((string) $xpath->evaluate('string('.$q.')'));
        $certificate = new Certificate($value('//ds:X509Certificate'));
        $hash = self::hash($xml);
        $digest = $value('//ds:Reference[@Id="invoiceSignedData"]/ds:DigestValue');
        $propsDigest = $value('//ds:Reference[@URI="#xadesSignedProperties"]/ds:DigestValue');
        $expectedProps = self::signedPropertiesHash(
            $value('//xades:SigningTime'),
            $value('//xades:CertDigest/ds:DigestValue'),
            $value('//ds:X509IssuerName'),
            $value('//ds:X509SerialNumber'),
        );

        return [
            'hash' => $hash === $digest,
            'signature' => openssl_verify(base64_decode($hash), base64_decode($value('//ds:SignatureValue')), $certificate->pem(), OPENSSL_ALGO_SHA256) === 1,
            'signed_properties' => $expectedProps === $propsDigest,
            'cert_digest' => $certificate->hash() === $value('//xades:CertDigest/ds:DigestValue'),
        ];
    }

    public static function load(string $xml): DOMDocument
    {
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;

        if (! $doc->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException('Invalid XML.');
        }

        return $doc;
    }

    public static function xpath(DOMDocument $doc): DOMXPath
    {
        $xpath = new DOMXPath($doc);

        foreach (self::NS as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }

        return $xpath;
    }

    private static function extension(Certificate $c, string $hash, string $signature, string $time): string
    {
        $props = self::signedProperties($time, $c->hash(), $c->issuer(), $c->serial(), false);
        $propsHash = self::signedPropertiesHash($time, $c->hash(), $c->issuer(), $c->serial());

        return "\n".'    <ext:UBLExtension>'."\n"
            .'        <ext:ExtensionURI>urn:oasis:names:specification:ubl:dsig:enveloped:xades</ext:ExtensionURI>'."\n"
            .'        <ext:ExtensionContent>'."\n"
            .'            <sig:UBLDocumentSignatures xmlns:sig="urn:oasis:names:specification:ubl:schema:xsd:CommonSignatureComponents-2" xmlns:sac="urn:oasis:names:specification:ubl:schema:xsd:SignatureAggregateComponents-2" xmlns:sbc="urn:oasis:names:specification:ubl:schema:xsd:SignatureBasicComponents-2">'."\n"
            .'                <sac:SignatureInformation>'."\n"
            .'                    <cbc:ID>urn:oasis:names:specification:ubl:signature:1</cbc:ID>'."\n"
            .'                    <sbc:ReferencedSignatureID>urn:oasis:names:specification:ubl:signature:Invoice</sbc:ReferencedSignatureID>'."\n"
            .'                    <ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#" Id="signature">'."\n"
            .'                        <ds:SignedInfo>'."\n"
            .'                            <ds:CanonicalizationMethod Algorithm="http://www.w3.org/2006/12/xml-c14n11"/>'."\n"
            .'                            <ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256"/>'."\n"
            .'                            <ds:Reference Id="invoiceSignedData" URI="">'."\n"
            .'                                <ds:Transforms>'."\n"
            .'                                    <ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116">'."\n"
            .'                                        <ds:XPath>not(//ancestor-or-self::ext:UBLExtensions)</ds:XPath>'."\n"
            .'                                    </ds:Transform>'."\n"
            .'                                    <ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116">'."\n"
            .'                                        <ds:XPath>not(//ancestor-or-self::cac:Signature)</ds:XPath>'."\n"
            .'                                    </ds:Transform>'."\n"
            .'                                    <ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116">'."\n"
            .'                                        <ds:XPath>not(//ancestor-or-self::cac:AdditionalDocumentReference[cbc:ID=\'QR\'])</ds:XPath>'."\n"
            .'                                    </ds:Transform>'."\n"
            .'                                    <ds:Transform Algorithm="http://www.w3.org/2006/12/xml-c14n11"/>'."\n"
            .'                                </ds:Transforms>'."\n"
            .'                                <ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>'."\n"
            .'                                <ds:DigestValue>'.$hash.'</ds:DigestValue>'."\n"
            .'                            </ds:Reference>'."\n"
            .'                            <ds:Reference Type="http://www.w3.org/2000/09/xmldsig#SignatureProperties" URI="#xadesSignedProperties">'."\n"
            .'                                <ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>'."\n"
            .'                                <ds:DigestValue>'.$propsHash.'</ds:DigestValue>'."\n"
            .'                            </ds:Reference>'."\n"
            .'                        </ds:SignedInfo>'."\n"
            .'                        <ds:SignatureValue>'.$signature.'</ds:SignatureValue>'."\n"
            .'                        <ds:KeyInfo>'."\n"
            .'                            <ds:X509Data>'."\n"
            .'                                <ds:X509Certificate>'.$c->raw().'</ds:X509Certificate>'."\n"
            .'                            </ds:X509Data>'."\n"
            .'                        </ds:KeyInfo>'."\n"
            .'                        <ds:Object>'."\n"
            .'                            <xades:QualifyingProperties xmlns:xades="http://uri.etsi.org/01903/v1.3.2#" Target="signature">'."\n"
            .'                                '.$props."\n"
            .'                            </xades:QualifyingProperties>'."\n"
            .'                        </ds:Object>'."\n"
            .'                    </ds:Signature>'."\n"
            .'                </sac:SignatureInformation>'."\n"
            .'            </sig:UBLDocumentSignatures>'."\n"
            .'        </ext:ExtensionContent>'."\n"
            .'    </ext:UBLExtension>'."\n"
            .'    ';
    }

    private static function signedProperties(string $time, string $certHash, string $issuer, string $serial, bool $forDigest): string
    {
        $ds = $forDigest ? ' xmlns:ds="http://www.w3.org/2000/09/xmldsig#"' : '';
        $xades = $forDigest ? ' xmlns:xades="http://uri.etsi.org/01903/v1.3.2#"' : '';
        $e = static fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<xades:SignedProperties'.$xades.' Id="xadesSignedProperties">'."\n"
            .'                                    <xades:SignedSignatureProperties>'."\n"
            .'                                        <xades:SigningTime>'.$e($time).'</xades:SigningTime>'."\n"
            .'                                        <xades:SigningCertificate>'."\n"
            .'                                            <xades:Cert>'."\n"
            .'                                                <xades:CertDigest>'."\n"
            .'                                                    <ds:DigestMethod'.$ds.' Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>'."\n"
            .'                                                    <ds:DigestValue'.$ds.'>'.$e($certHash).'</ds:DigestValue>'."\n"
            .'                                                </xades:CertDigest>'."\n"
            .'                                                <xades:IssuerSerial>'."\n"
            .'                                                    <ds:X509IssuerName'.$ds.'>'.$e($issuer).'</ds:X509IssuerName>'."\n"
            .'                                                    <ds:X509SerialNumber'.$ds.'>'.$e($serial).'</ds:X509SerialNumber>'."\n"
            .'                                                </xades:IssuerSerial>'."\n"
            .'                                            </xades:Cert>'."\n"
            .'                                        </xades:SigningCertificate>'."\n"
            .'                                    </xades:SignedSignatureProperties>'."\n"
            .'                                </xades:SignedProperties>';
    }
}
