<?php

namespace QalamStore;

use QalamStore\Models\Product;
use QalamStore\Models\Variant;
use QalamStore\Support\Money;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Products to and from a CSV file (Excel, Google Sheets, or an export from another store). Prices are
 * written as amounts (125.50); a row updates the product with the same SKU, or else the same name.
 * Columns missing from the file leave those details of existing products as they are. A row with an
 * option name is an option (size, colour…) of the product with that SKU or name.
 */
final class ProductCsv
{
    public const COLUMNS = ['sku', 'name', 'category', 'price', 'compare_price', 'stock', 'summary', 'description', 'active', 'option', 'option_sku', 'option_price', 'option_stock'];

    public const MAX_ROWS = 2000;

    private static object $keep;

    public static function export(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS);

            Product::query()->with(['variants' => fn ($q) => $q->orderBy('sort')->orderBy('id')])->orderBy('sort')->orderBy('id')->chunk(500, function ($products) use ($out) {
                foreach ($products as $p) {
                    fputcsv($out, \App\Core\Documents\Csv::row([
                        (string) $p->sku, (string) $p->name, (string) $p->category,
                        Money::decimal((int) $p->price), $p->compare_price ? Money::decimal((int) $p->compare_price) : '',
                        $p->stock === null ? '' : (string) $p->stock, (string) $p->summary, (string) $p->description, $p->is_active ? '1' : '0',
                        '', '', '', '',
                    ]));

                    foreach ($p->variants as $v) {
                        fputcsv($out, \App\Core\Documents\Csv::row([
                            (string) $p->sku, (string) $p->name, '', '', '', '', '', '', $v->is_active ? '1' : '0',
                            (string) $v->name, (string) $v->sku, $v->price === null ? '' : Money::decimal((int) $v->price), $v->stock === null ? '' : (string) $v->stock,
                        ]));
                    }
                }
            });

            fclose($out);
        }, 'products-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{created: int, updated: int, skipped: int, options: int} */
    public static function import(string $path): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'options' => 0];
        self::$keep ??= new \stdClass;
        $handle = fopen($path, 'r');

        if ($handle === false) {
            return $result;
        }

        try {
            $first = (string) fgets($handle);
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', self::cell((string) $h)) ?? '')), str_getcsv($first, $delimiter));
            $rows = 0;

            while (($cells = fgetcsv($handle, 0, $delimiter)) !== false && $rows++ < self::MAX_ROWS) {
                $row = [];

                foreach ($header as $i => $key) {
                    $row[$key] = self::cell((string) ($cells[$i] ?? ''));
                }

                $name = mb_substr(strip_tags($row['name'] ?? ''), 0, 200);
                $sku = mb_substr(strip_tags($row['sku'] ?? ''), 0, 80);
                $option = mb_substr(strip_tags($row['option'] ?? ''), 0, 120);

                if ($option !== '') {
                    $product = ($sku !== '' ? Product::query()->where('sku', $sku)->first() : null)
                        ?? ($name !== '' ? Product::query()->where('name', $name)->first() : null);

                    if (! $product || ! self::importOption($product, $option, $row)) {
                        $result['skipped']++;

                        continue;
                    }

                    $result['options']++;

                    continue;
                }

                $price = self::number($row['price'] ?? '');

                if ($name === '' || ! is_numeric($price)) {
                    $result['skipped']++;

                    continue;
                }

                $values = array_filter([
                    'name' => $name,
                    'sku' => isset($row['sku']) ? ($sku !== '' ? $sku : null) : self::$keep,
                    'category' => isset($row['category']) ? (mb_substr(strip_tags($row['category']), 0, 80) ?: null) : self::$keep,
                    'price' => max(0, Money::fromInput($price)),
                    'compare_price' => isset($row['compare_price']) ? ($row['compare_price'] === '' ? null : max(0, Money::fromInput(self::number($row['compare_price'])))) : self::$keep,
                    'stock' => isset($row['stock']) ? ($row['stock'] === '' ? null : max(0, (int) self::number($row['stock']))) : self::$keep,
                    'summary' => isset($row['summary']) ? mb_substr(strip_tags($row['summary']), 0, 300) : self::$keep,
                    'description' => isset($row['description']) ? mb_substr(strip_tags($row['description']), 0, 20000) : self::$keep,
                    'is_active' => isset($row['active']) ? self::flag($row['active']) : self::$keep,
                ], fn ($v) => $v !== self::$keep);

                $product = ($sku !== '' ? Product::query()->where('sku', $sku)->first() : null) ?? Product::query()->where('name', $name)->first();

                if ($product) {
                    $product->update($values);
                    $result['updated']++;
                } else {
                    Product::query()->create($values);
                    $result['created']++;
                }
            }
        } finally {
            fclose($handle);
        }

        return $result;
    }

    /** Adds or updates one option of the product: matched by its own SKU, or else by its name. */
    private static function importOption(Product $product, string $name, array $row): bool
    {
        $sku = mb_substr(strip_tags($row['option_sku'] ?? ''), 0, 80);
        $price = self::number($row['option_price'] ?? '');

        if ($price !== '' && ! is_numeric($price)) {
            return false;
        }

        $values = array_filter([
            'name' => $name,
            'sku' => isset($row['option_sku']) ? ($sku !== '' ? $sku : null) : self::$keep,
            'price' => isset($row['option_price']) ? ($price === '' ? null : max(0, Money::fromInput($price))) : self::$keep,
            'stock' => isset($row['option_stock']) ? ($row['option_stock'] === '' ? null : max(0, (int) self::number($row['option_stock']))) : self::$keep,
            'is_active' => isset($row['active']) ? self::flag($row['active']) : self::$keep,
        ], fn ($v) => $v !== self::$keep);

        $variant = ($sku !== '' ? $product->variants()->where('sku', $sku)->first() : null)
            ?? $product->variants()->where('name', $name)->first();

        if ($variant instanceof Variant) {
            $variant->update($values);
        } else {
            $product->variants()->create($values + ['sort' => $product->variants()->exists() ? (int) $product->variants()->max('sort') + 1 : 0]);
        }

        return true;
    }

    private static function number(string $value): string
    {
        return str_replace([',', '٬', '٫'], ['', '', '.'], strtr($value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
    }

    /** One cell as UTF-8 text: Arabic Excel saves CSV files as Windows-1256, and the export guards formulas with a leading quote. */
    private static function cell(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = (string) iconv('CP1256', 'UTF-8//IGNORE', $value);
        }

        $value = trim($value);

        return preg_match("/^'[=+\-@]/", $value) ? substr($value, 1) : $value;
    }

    private static function flag(string $value): bool
    {
        return ! in_array(mb_strtolower($value), ['0', 'no', 'false', 'لا'], true);
    }
}
