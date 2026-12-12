<?php

namespace QalamInvoice\Zatca;

final class Xml
{
    public const EXTENSIONS = '@@QALAM_UBL_EXTENSIONS@@';

    public const QR = '@@QALAM_QR@@';

    public const INITIAL_PIH = 'NWZlY2ViNjZmZmM4NmYzOGQ5NTI3ODZjNmQ2OTZjNzljMmRiYzIzOWRkNGU5MWI0NjcyOWQ3M2EyN2ZiNTdlOQ==';

    public static function build(array $d): string
    {
        $simplified = $d['scope'] === 'simplified';
        $x = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2">'."\n"
            .'    <ext:UBLExtensions>'.self::EXTENSIONS.'</ext:UBLExtensions>'."\n"
            .'    <cbc:ProfileID>reporting:1.0</cbc:ProfileID>'."\n"
            .'    <cbc:ID>'.self::e($d['number']).'</cbc:ID>'."\n"
            .'    <cbc:UUID>'.self::e($d['uuid']).'</cbc:UUID>'."\n"
            .'    <cbc:IssueDate>'.self::e($d['issue_date']).'</cbc:IssueDate>'."\n"
            .'    <cbc:IssueTime>'.self::e($d['issue_time']).'</cbc:IssueTime>'."\n"
            .'    <cbc:InvoiceTypeCode name="'.Codes::transaction($d['scope']).'">'.Codes::TYPE_CODES[$d['kind']].'</cbc:InvoiceTypeCode>'."\n"
            .'    <cbc:DocumentCurrencyCode>SAR</cbc:DocumentCurrencyCode>'."\n"
            .'    <cbc:TaxCurrencyCode>SAR</cbc:TaxCurrencyCode>'."\n";

        if ($d['kind'] !== 'invoice') {
            $x .= '    <cac:BillingReference>'."\n"
                .'        <cac:InvoiceDocumentReference>'."\n"
                .'            <cbc:ID>'.self::e($d['billing_reference']).'</cbc:ID>'."\n"
                .'        </cac:InvoiceDocumentReference>'."\n"
                .'    </cac:BillingReference>'."\n";
        }

        $x .= '    <cac:AdditionalDocumentReference>'."\n"
            .'        <cbc:ID>ICV</cbc:ID>'."\n"
            .'        <cbc:UUID>'.(int) $d['icv'].'</cbc:UUID>'."\n"
            .'    </cac:AdditionalDocumentReference>'."\n"
            .'    <cac:AdditionalDocumentReference>'."\n"
            .'        <cbc:ID>PIH</cbc:ID>'."\n"
            .'        <cac:Attachment>'."\n"
            .'            <cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">'.self::e($d['pih']).'</cbc:EmbeddedDocumentBinaryObject>'."\n"
            .'        </cac:Attachment>'."\n"
            .'    </cac:AdditionalDocumentReference>'."\n"
            .'    <cac:AdditionalDocumentReference>'."\n"
            .'        <cbc:ID>QR</cbc:ID>'."\n"
            .'        <cac:Attachment>'."\n"
            .'            <cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">'.self::QR.'</cbc:EmbeddedDocumentBinaryObject>'."\n"
            .'        </cac:Attachment>'."\n"
            .'    </cac:AdditionalDocumentReference>'."\n"
            .'    <cac:Signature>'."\n"
            .'        <cbc:ID>urn:oasis:names:specification:ubl:signature:Invoice</cbc:ID>'."\n"
            .'        <cbc:SignatureMethod>urn:oasis:names:specification:ubl:dsig:enveloped:xades</cbc:SignatureMethod>'."\n"
            .'    </cac:Signature>'."\n"
            .'    <cac:AccountingSupplierParty>'."\n"
            .self::party($d['seller'], true, '        ')
            .'    </cac:AccountingSupplierParty>'."\n";

        $buyer = array_filter((array) ($d['buyer'] ?? []), fn ($v) => $v !== null && $v !== '');

        if ($buyer === [] || ($simplified && ! isset($buyer['name']) && ! isset($buyer['vat']) && ! isset($buyer['id']))) {
            $x .= '    <cac:AccountingCustomerParty/>'."\n";
        } else {
            $x .= '    <cac:AccountingCustomerParty>'."\n"
                .self::party($buyer, false, '        ')
                .'    </cac:AccountingCustomerParty>'."\n";
        }

        if (! empty($d['supply_date'])) {
            $x .= '    <cac:Delivery>'."\n"
                .'        <cbc:ActualDeliveryDate>'.self::e($d['supply_date']).'</cbc:ActualDeliveryDate>'."\n"
                .(! empty($d['supply_end_date']) ? '        <cbc:LatestDeliveryDate>'.self::e($d['supply_end_date']).'</cbc:LatestDeliveryDate>'."\n" : '')
                .'    </cac:Delivery>'."\n";
        }

        $x .= '    <cac:PaymentMeans>'."\n"
            .'        <cbc:PaymentMeansCode>'.self::e($d['payment_means'] ?: '10').'</cbc:PaymentMeansCode>'."\n"
            .($d['kind'] !== 'invoice' ? '        <cbc:InstructionNote>'.self::e($d['reason']).'</cbc:InstructionNote>'."\n" : '')
            .'    </cac:PaymentMeans>'."\n"
            .'    <cac:TaxTotal>'."\n"
            .'        <cbc:TaxAmount currencyID="SAR">'.self::amount($d['totals']['vat']).'</cbc:TaxAmount>'."\n"
            .'    </cac:TaxTotal>'."\n"
            .'    <cac:TaxTotal>'."\n"
            .'        <cbc:TaxAmount currencyID="SAR">'.self::amount($d['totals']['vat']).'</cbc:TaxAmount>'."\n";

        foreach ($d['subtotals'] as $s) {
            $x .= '        <cac:TaxSubtotal>'."\n"
                .'            <cbc:TaxableAmount currencyID="SAR">'.self::amount($s['taxable']).'</cbc:TaxableAmount>'."\n"
                .'            <cbc:TaxAmount currencyID="SAR">'.self::amount($s['vat']).'</cbc:TaxAmount>'."\n"
                .'            <cac:TaxCategory>'."\n"
                .'                <cbc:ID schemeID="UN/ECE 5305" schemeAgencyID="6">'.self::e($s['category']).'</cbc:ID>'."\n"
                .'                <cbc:Percent>'.self::percent($s['rate']).'</cbc:Percent>'."\n"
                .($s['category'] !== 'S'
                    ? '                <cbc:TaxExemptionReasonCode>'.self::e($s['exemption_code']).'</cbc:TaxExemptionReasonCode>'."\n"
                    .'                <cbc:TaxExemptionReason>'.self::e($s['exemption_reason']).'</cbc:TaxExemptionReason>'."\n"
                    : '')
                .'                <cac:TaxScheme>'."\n"
                .'                    <cbc:ID schemeID="UN/ECE 5153" schemeAgencyID="6">VAT</cbc:ID>'."\n"
                .'                </cac:TaxScheme>'."\n"
                .'            </cac:TaxCategory>'."\n"
                .'        </cac:TaxSubtotal>'."\n";
        }

        $t = $d['totals'];
        $x .= '    </cac:TaxTotal>'."\n"
            .'    <cac:LegalMonetaryTotal>'."\n"
            .'        <cbc:LineExtensionAmount currencyID="SAR">'.self::amount($t['subtotal']).'</cbc:LineExtensionAmount>'."\n"
            .'        <cbc:TaxExclusiveAmount currencyID="SAR">'.self::amount($t['subtotal']).'</cbc:TaxExclusiveAmount>'."\n"
            .'        <cbc:TaxInclusiveAmount currencyID="SAR">'.self::amount($t['total']).'</cbc:TaxInclusiveAmount>'."\n"
            .'        <cbc:AllowanceTotalAmount currencyID="SAR">0.00</cbc:AllowanceTotalAmount>'."\n"
            .'        <cbc:PrepaidAmount currencyID="SAR">0.00</cbc:PrepaidAmount>'."\n"
            .((int) ($t['rounding'] ?? 0) !== 0 ? '        <cbc:PayableRoundingAmount currencyID="SAR">'.self::amount((int) $t['rounding']).'</cbc:PayableRoundingAmount>'."\n" : '')
            .'        <cbc:PayableAmount currencyID="SAR">'.self::amount($t['total'] + (int) ($t['rounding'] ?? 0)).'</cbc:PayableAmount>'."\n"
            .'    </cac:LegalMonetaryTotal>'."\n";

        foreach (array_values($d['lines']) as $i => $l) {
            $x .= '    <cac:InvoiceLine>'."\n"
                .'        <cbc:ID>'.($i + 1).'</cbc:ID>'."\n"
                .'        <cbc:InvoicedQuantity unitCode="'.self::e($l['unit_code'] ?? 'PCE').'">'.self::quantity($l['quantity']).'</cbc:InvoicedQuantity>'."\n"
                .'        <cbc:LineExtensionAmount currencyID="SAR">'.self::amount($l['net']).'</cbc:LineExtensionAmount>'."\n";

            if ($l['discount'] > 0) {
                $x .= '        <cac:AllowanceCharge>'."\n"
                    .'            <cbc:ChargeIndicator>false</cbc:ChargeIndicator>'."\n"
                    .'            <cbc:AllowanceChargeReasonCode>95</cbc:AllowanceChargeReasonCode>'."\n"
                    .'            <cbc:AllowanceChargeReason>Discount</cbc:AllowanceChargeReason>'."\n"
                    .'            <cbc:Amount currencyID="SAR">'.self::amount($l['discount']).'</cbc:Amount>'."\n"
                    .'        </cac:AllowanceCharge>'."\n";
            }

            $x .= '        <cac:TaxTotal>'."\n"
                .'            <cbc:TaxAmount currencyID="SAR">'.self::amount($l['vat']).'</cbc:TaxAmount>'."\n"
                .'            <cbc:RoundingAmount currencyID="SAR">'.self::amount($l['total']).'</cbc:RoundingAmount>'."\n"
                .'        </cac:TaxTotal>'."\n"
                .'        <cac:Item>'."\n"
                .'            <cbc:Name>'.self::e($l['name']).'</cbc:Name>'."\n"
                .'            <cac:ClassifiedTaxCategory>'."\n"
                .'                <cbc:ID>'.self::e($l['category']).'</cbc:ID>'."\n"
                .'                <cbc:Percent>'.self::percent($l['rate']).'</cbc:Percent>'."\n"
                .'                <cac:TaxScheme>'."\n"
                .'                    <cbc:ID>VAT</cbc:ID>'."\n"
                .'                </cac:TaxScheme>'."\n"
                .'            </cac:ClassifiedTaxCategory>'."\n"
                .'        </cac:Item>'."\n"
                .'        <cac:Price>'."\n"
                .'            <cbc:PriceAmount currencyID="SAR">'.\QalamInvoice\Support\Calculator::price((float) $l['price']).'</cbc:PriceAmount>'."\n"
                .'        </cac:Price>'."\n"
                .'    </cac:InvoiceLine>'."\n";
        }

        return $x.'</Invoice>'."\n";
    }

    private static function party(array $p, bool $seller, string $i): string
    {
        $x = $i.'<cac:Party>'."\n";

        if (! empty($p['id']) && ! empty($p['id_scheme']) && ($seller || empty($p['vat']))) {
            $x .= $i.'    <cac:PartyIdentification>'."\n"
                .$i.'        <cbc:ID schemeID="'.self::e($p['id_scheme']).'">'.self::e($p['id']).'</cbc:ID>'."\n"
                .$i.'    </cac:PartyIdentification>'."\n";
        }

        $address = array_filter([
            'StreetName' => $p['street'] ?? null,
            'BuildingNumber' => $p['building'] ?? null,
            'PlotIdentification' => $p['additional'] ?? null,
            'CitySubdivisionName' => $p['district'] ?? null,
            'CityName' => $p['city'] ?? null,
            'PostalZone' => $p['postal'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        if ($seller || $address !== []) {
            $x .= $i.'    <cac:PostalAddress>'."\n";

            foreach ($address as $tag => $value) {
                $x .= $i.'        <cbc:'.$tag.'>'.self::e($value).'</cbc:'.$tag.'>'."\n";
            }

            $x .= $i.'        <cac:Country>'."\n"
                .$i.'            <cbc:IdentificationCode>'.self::e($p['country'] ?? 'SA').'</cbc:IdentificationCode>'."\n"
                .$i.'        </cac:Country>'."\n"
                .$i.'    </cac:PostalAddress>'."\n";
        }

        if (! empty($p['vat'])) {
            $x .= $i.'    <cac:PartyTaxScheme>'."\n"
                .$i.'        <cbc:CompanyID>'.self::e($p['vat']).'</cbc:CompanyID>'."\n"
                .$i.'        <cac:TaxScheme>'."\n"
                .$i.'            <cbc:ID>VAT</cbc:ID>'."\n"
                .$i.'        </cac:TaxScheme>'."\n"
                .$i.'    </cac:PartyTaxScheme>'."\n";
        }

        if (! empty($p['name'])) {
            $x .= $i.'    <cac:PartyLegalEntity>'."\n"
                .$i.'        <cbc:RegistrationName>'.self::e($p['name']).'</cbc:RegistrationName>'."\n"
                .$i.'    </cac:PartyLegalEntity>'."\n";
        }

        return $x.$i.'</cac:Party>'."\n";
    }

    public static function amount(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
    }

    public static function percent(float $rate): string
    {
        return number_format($rate, 2, '.', '');
    }

    public static function quantity(float $quantity): string
    {
        return number_format($quantity, 3, '.', '');
    }

    public static function e(mixed $value): string
    {
        return str_replace('@', '&#64;', htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
}
