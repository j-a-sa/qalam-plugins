<?php

namespace QalamInvoice\Document;

use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Storage;
use QalamInvoice\Config;
use QalamInvoice\Models\Invoice;
use QalamInvoice\Models\InvoiceItem;
use QalamInvoice\Support\Calculator;
use App\Core\Documents\Dates;
use QalamInvoice\Support\Display;
use QalamInvoice\Support\Seller;
use App\Core\Documents\Text;
use QalamInvoice\Support\Words;
use QalamInvoice\Zatca\Codes;
use Throwable;

final class Builder
{
    public const PRIVATE_DISK = 'local';

    public const PRIVATE_DIR = 'qalam-invoice';

    public static function build(Invoice $i, string $mode = 'pdf'): array
    {
        $config = Config::get();
        $show = Display::resolve($i->display ?? $config['display']);
        $items = $i->items()->get();
        $seller = is_array($i->seller) && $i->seller !== [] ? array_replace(Seller::current(), $i->seller) : Seller::current();
        $tax = $i->isTax();
        $hasDiscount = $items->contains(fn (InvoiceItem $x) => (int) $x->line_discount > 0);
        $customerAddress = implode('، ', array_filter([
            trim(Text::digits($i->customer_building).' '.trim((string) $i->customer_street)),
            trim((string) $i->customer_district),
            trim(trim((string) $i->customer_city).' '.trim((string) $i->customer_postal)),
            strtoupper((string) $i->customer_country) !== 'SA' ? strtoupper((string) $i->customer_country) : '',
        ]));

        if (filled($i->customer_additional)) {
            $customerAddress .= ($customerAddress !== '' ? ' — ' : '').'رقم إضافي '.Text::digits($i->customer_additional);
        }

        $lines = $items->values()->map(fn (InvoiceItem $x, int $n) => [
            'n' => $n + 1,
            'name_ar' => trim((string) $x->name_ar),
            'name_en' => trim((string) $x->name_en),
            'description' => trim((string) $x->description),
            'sku' => (string) $x->sku,
            'unit_ar' => trim((string) ($x->unit_ar ?: $x->unit_en)),
            'unit_en' => trim((string) $x->unit_en),
            'quantity' => Text::quantity((float) $x->quantity),
            'unit_price' => number_format((float) $x->price_net, 2, '.', ','),
            'discount' => (int) $x->line_discount > 0 ? Calculator::money((int) $x->line_discount) : '—',
            'net' => Calculator::money((int) $x->line_net),
            'rate' => $tax ? Text::percent((float) $x->vat_rate).'%'.($x->tax_category !== 'S' ? ' ('.$x->tax_category.')' : '') : '',
            'vat' => Calculator::money((int) $x->line_vat),
            'total' => Calculator::money((int) $x->line_total),
        ])->all();

        $exemptions = $tax ? array_values(array_filter(array_map(fn (array $s) => $s['category'] !== 'S' ? [
            'category' => $s['category'],
            'code' => (string) $s['exemption_code'],
            'text_en' => (string) $s['exemption_reason'],
            'text_ar' => Codes::EXEMPTIONS[$s['exemption_code']][2] ?? '',
            'amount' => Calculator::money((int) $s['taxable']),
        ] : null, $i->subtotals()))) : [];

        [$titleAr, $titleEn] = self::title($i);
        $qr = $i->isIssued() && $tax && filled($i->qr) ? ($mode === 'pdf' ? Qr::file((string) $i->qr, storage_path('framework/cache/qalam-invoice')) : Qr::dataUri((string) $i->qr)) : null;
        $issued = $i->issued_at?->copy()->setTimezone('Asia/Riyadh');

        return [
            'mode' => $mode,
            'accent' => Config::accent(),
            'paper' => Config::paper(),
            'show' => $show,
            'tax' => $tax,
            'draft' => $i->isDraft(),
            'kind' => $i->kind,
            'scope' => $i->scope,
            'title_ar' => $titleAr,
            'title_en' => $titleEn,
            'logo' => $show['logo'] ? self::asset(self::logoPath(), $mode) : null,
            'signature' => $show['signature'] ? self::privateAsset($config['signature'] ?? null, $mode) : null,
            'stamp' => $show['stamp'] ? self::privateAsset($config['stamp'] ?? null, $mode) : null,
            'seller' => [
                'name_ar' => $seller['name_ar'] ?: ($seller['name_en'] ? '' : $seller['site']),
                'name_en' => $seller['name_en'],
                'cr' => $seller['cr'],
                'id' => $seller['id_scheme'] !== 'CRN' ? $seller['id'] : '',
                'vat' => $seller['vat'],
                'address' => Seller::addressLine($seller),
                'phone' => $seller['phone'],
                'email' => $seller['email'],
            ],
            'number' => $i->displayNumber(),
            'date' => Dates::gregorian($i->issue_date ?? now()),
            'time' => $issued ? $issued->format('H:i:s') : '',
            'date_hijri_ar' => Dates::hijri($i->issue_date ?? now(), 'ar'),
            'supply_date' => Dates::gregorian($i->supply_date).($i->supply_end_date ? ' — '.Dates::gregorian($i->supply_end_date) : ''),
            'due_date' => Dates::gregorian($i->due_date),
            'original_number' => (string) ($i->original_number ?: $i->original?->number),
            'original_date' => Dates::gregorian($i->original_date ?? $i->original?->issue_date),
            'reason' => trim((string) $i->reason),
            'payment_means' => (string) $i->payment_means,
            'reference' => trim((string) $i->reference),
            'customer' => [
                'name' => trim((string) $i->customer_name),
                'vat' => Text::digits($i->customer_vat),
                'id_scheme' => (string) $i->customer_id_scheme,
                'id' => (string) $i->customer_id_number,
                'address' => $customerAddress,
                'phone' => trim((string) $i->customer_phone),
                'email' => trim((string) $i->customer_email),
            ],
            'lines' => $lines,
            'has_discount' => $hasDiscount,
            'exemptions' => $exemptions,
            'totals' => [
                'gross' => Calculator::money((int) $i->gross),
                'discount' => Calculator::money((int) $i->discount),
                'subtotal' => Calculator::money((int) $i->subtotal),
                'vat' => Calculator::money((int) $i->vat),
                'total' => Calculator::money((int) $i->total),
                'rounding' => (int) $i->rounding !== 0 ? Calculator::money((int) $i->rounding) : null,
                'payable' => Calculator::money($i->payable()),
                'rate' => Text::percent((float) $i->vat_rate),
            ],
            'currency' => \App\Core\Business\Currency::symbol('ar'),
            'amounts_note_ar' => 'المبالغ ب'.implode(' ', array_map(fn (string $word) => 'ال'.$word, explode(' ', \App\Core\Business\Currency::names()['ar_major']))).'.',
            'amounts_note_en' => 'Amounts in '.\App\Core\Business\Currency::names()['en_majors'].'.',
            'words_ar' => Words::arabic($i->payable()),
            'words_en' => Words::english($i->payable()),
            'notes_ar' => trim((string) $i->notes_ar),
            'notes_en' => trim((string) $i->notes_en),
            'terms_ar' => trim((string) $i->terms_ar),
            'terms_en' => trim((string) $i->terms_en),
            'bank' => [
                'name' => trim((string) $config['bank_name']),
                'account' => trim((string) $config['bank_account_name']),
                'iban' => trim((string) $config['iban']),
            ],
            'signatory' => [
                'name' => trim((string) $config['signatory_name']),
                'title' => trim((string) $config['signatory_title']),
            ],
            'qr' => $qr,
            'footer_line' => implode(' — ', array_filter([
                $show['legal_name'] ? ($seller['name_ar'] ?: $seller['name_en']) : '',
                $show['cr'] && $seller['cr'] !== '' ? 'س.ت '.$seller['cr'] : '',
                $tax && $seller['vat'] !== '' ? 'الرقم الضريبي '.$seller['vat'] : '',
            ])),
            'font_url' => [
                'R' => route('qalam-invoice.font', ['weight' => 'regular']),
                'B' => route('qalam-invoice.font', ['weight' => 'bold']),
            ],
            'pdf_url' => route('qalam-invoice.pdf', ['id' => $i->id]),
            'back_url' => self::backUrl($i),
            'autoprint' => false,
        ];
    }

    public static function title(Invoice $i): array
    {
        if ($i->kind === 'credit') {
            return ['إشعار دائن', 'CREDIT NOTE'];
        }

        if ($i->kind === 'debit') {
            return ['إشعار مدين', 'DEBIT NOTE'];
        }

        if (! $i->isTax()) {
            return ['فاتورة', 'INVOICE'];
        }

        return $i->scope === 'simplified' ? ['فاتورة ضريبية مبسطة', 'SIMPLIFIED TAX INVOICE'] : ['فاتورة ضريبية', 'TAX INVOICE'];
    }

    private static function backUrl(Invoice $i): string
    {
        try {
            return \QalamInvoice\Filament\Resources\Invoices\InvoiceResource::getUrl($i->isDraft() ? 'edit' : 'view', ['record' => $i]);
        } catch (Throwable) {
            return url('/admin');
        }
    }

    private static function logoPath(): ?string
    {
        $settings = app(Settings::class);

        foreach (['general.logo', 'general.logo_light'] as $key) {
            $path = $settings->get($key);

            if (is_string($path) && $path !== '') {
                return $path;
            }
        }

        return null;
    }

    private static function privateAsset(mixed $path, string $mode): ?string
    {
        $path = is_array($path) ? (reset($path) ?: null) : $path;

        if (! is_string($path) || $path === '' || ! str_starts_with($path, self::PRIVATE_DIR.'/')) {
            return null;
        }

        try {
            $disk = Storage::disk(self::PRIVATE_DISK);

            if (! $disk->exists($path)) {
                return null;
            }

            if ($mode === 'pdf') {
                return $disk->path($path);
            }

            $mime = $disk->mimeType($path) ?: 'image/png';

            return str_starts_with($mime, 'image/') ? 'data:'.$mime.';base64,'.base64_encode((string) $disk->get($path)) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function asset(?string $path, string $mode): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        try {
            $disk = Storage::disk('uploads');

            if (! $disk->exists($path)) {
                return null;
            }

            return $mode === 'pdf' ? $disk->path($path) : $disk->url($path);
        } catch (Throwable) {
            return null;
        }
    }
}
