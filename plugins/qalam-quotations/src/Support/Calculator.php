<?php

namespace QalamQuotations\Support;

use App\Core\Business\VatCalculator;

final class Calculator
{
    public static function halalas(mixed $value): int
    {
        return VatCalculator::halalas($value);
    }

    public static function quantity(mixed $value): float
    {
        return VatCalculator::quantity($value);
    }

    /**
     * Totals with the invoice rules (Qalam core VatCalculator): a taxable line is standard rated, any
     * other line zero rated, and the VAT of the quotation is worked out per rate from the summed net
     * amounts, so a quotation and the invoice made from it show the same totals.
     */
    public static function totals(array $lines, float $rate, bool $inclusive): array
    {
        $document = VatCalculator::document(array_map(fn (array $line) => [
            'quantity' => $line['quantity'] ?? 0,
            'unit_price' => $line['unit_price'] ?? 0,
            'discount_percent' => $line['discount_percent'] ?? 0,
            'tax_category' => ($line['taxable'] ?? true) ? 'S' : 'Z',
        ], $lines), $rate, $inclusive);

        return [
            'gross' => $document['gross'],
            'discount' => $document['discount'],
            'subtotal' => $document['subtotal'],
            'vat' => $document['vat'],
            'total' => $document['payable'],
            'rounding' => $document['rounding'],
            'lines' => array_map(fn (array $line) => [
                'gross' => $line['gross'],
                'discount' => $line['discount'],
                'subtotal' => $line['net'],
                'vat' => $line['vat'],
                'total' => $line['total'],
            ], $document['lines']),
        ];
    }

    public static function money(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', ',');
    }

    public static function decimal(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
    }
}
