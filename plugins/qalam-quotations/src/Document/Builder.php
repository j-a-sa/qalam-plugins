<?php

namespace QalamQuotations\Document;

use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Storage;
use QalamQuotations\Config;
use QalamQuotations\Models\Quotation;
use QalamQuotations\Models\QuotationItem;
use QalamQuotations\Support\Calculator;
use App\Core\Documents\Dates;
use QalamQuotations\Support\Display;
use App\Core\Documents\Text;
use QalamQuotations\Support\Words;
use QalamSaudiBusiness\Business;
use Throwable;

final class Builder
{
    public static function build(Quotation $q, string $mode = 'pdf'): array
    {
        $config = Config::get();
        $show = Display::resolve($q->display ?? $config['display']);
        $items = $q->items()->get();
        $seller = self::seller();
        $hasDiscount = $items->contains(fn (QuotationItem $i) => (int) $i->line_discount > 0);
        $hasVat = (float) $q->vat_rate > 0;

        $lines = $items->values()->map(fn (QuotationItem $i, int $n) => [
            'n' => $n + 1,
            'name_ar' => trim((string) $i->name_ar),
            'name_en' => trim((string) $i->name_en),
            'description' => trim((string) $i->description),
            'sku' => (string) $i->sku,
            'unit_ar' => trim((string) ($i->unit_ar ?: $i->unit_en)),
            'unit_en' => trim((string) $i->unit_en),
            'quantity' => Text::quantity((float) $i->quantity),
            'unit_price' => Calculator::money(Calculator::halalas($i->unit_price)),
            'discount' => (int) $i->line_discount > 0 ? Calculator::money((int) $i->line_discount).' ('.Text::percent((float) $i->discount_percent).'%)' : '—',
            'vat' => $i->taxable ? Calculator::money((int) $i->line_vat) : '—',
            'total' => Calculator::money((int) $i->line_total),
        ])->all();

        $file = fn (?string $path) => self::asset($path, $mode);

        return [
            'mode' => $mode,
            'accent' => Config::accent(),
            'paper' => Config::paper(),
            'show' => $show,
            'logo' => $show['logo'] ? $file(self::logoPath()) : null,
            'signature' => $show['signature'] ? self::privateAsset($config['signature'] ?? null, $mode) : null,
            'stamp' => $show['stamp'] ? self::privateAsset($config['stamp'] ?? null, $mode) : null,
            'seller' => $seller,
            'number' => (string) $q->number,
            'date' => Dates::gregorian($q->issue_date),
            'date_hijri_ar' => Dates::hijri($q->issue_date, 'ar'),
            'valid_until' => Dates::gregorian($q->valid_until),
            'subject_ar' => trim((string) $q->subject_ar),
            'subject_en' => trim((string) $q->subject_en),
            'customer' => [
                'name' => trim((string) $q->customer_name),
                'company' => trim((string) $q->customer_company),
                'vat' => Text::digits($q->customer_vat),
                'cr' => Text::digits($q->customer_cr),
                'phone' => trim((string) $q->customer_phone),
                'email' => trim((string) $q->customer_email),
                'address' => trim((string) $q->customer_address),
            ],
            'lines' => $lines,
            'has_discount' => $show['discount'] && $hasDiscount,
            'has_vat' => $show['vat_column'] && $hasVat,
            'totals' => [
                'gross' => Calculator::money((int) $q->gross),
                'discount' => Calculator::money((int) $q->discount),
                'subtotal' => Calculator::money((int) $q->subtotal),
                'vat' => Calculator::money((int) $q->vat),
                'total' => Calculator::money((int) $q->total),
                'rounding' => ($roundingDiff = (int) $q->total - (int) $q->subtotal - (int) $q->vat) !== 0 ? Calculator::money($roundingDiff) : null,
                'rate' => Text::percent((float) $q->vat_rate),
            ],
            'currency' => \App\Core\Business\Currency::symbol('ar'),
            'words_ar' => Words::arabic((int) $q->total),
            'words_en' => Words::english((int) $q->total),
            'vat_note_ar' => ($hasVat ? ($q->prices_include_vat ? 'أسعار الوحدات شاملة ضريبة القيمة المضافة. ' : 'أسعار الوحدات غير شاملة ضريبة القيمة المضافة. ') : '').'المبالغ ب'.implode(' ', array_map(fn (string $word) => 'ال'.$word, explode(' ', \App\Core\Business\Currency::names()['ar_major']))).'.',
            'vat_note_en' => ($hasVat ? ($q->prices_include_vat ? 'Unit prices include VAT. ' : 'Unit prices exclude VAT. ') : '').'Amounts in '.\App\Core\Business\Currency::names()['en_majors'].'.',
            'notes_ar' => trim((string) $q->notes_ar),
            'notes_en' => trim((string) $q->notes_en),
            'terms_ar' => trim((string) $q->terms_ar),
            'terms_en' => trim((string) $q->terms_en),
            'bank' => [
                'name' => trim((string) $config['bank_name']),
                'account' => trim((string) $config['bank_account_name']),
                'iban' => trim((string) $config['iban']),
            ],
            'signatory' => [
                'name' => trim((string) $config['signatory_name']),
                'title' => trim((string) $config['signatory_title']),
            ],
            'footer_line' => implode(' — ', array_filter([
                $show['legal_name'] ? ($seller['name_ar'] ?: $seller['name_en']) : '',
                $show['cr'] && $seller['cr'] !== '' ? 'س.ت '.$seller['cr'] : '',
                $show['vat'] && $seller['vat'] !== '' ? 'الرقم الضريبي '.$seller['vat'] : '',
            ])),
            'font_url' => [
                'R' => route('qalam-quotations.font', ['weight' => 'regular']),
                'B' => route('qalam-quotations.font', ['weight' => 'bold']),
            ],
            'pdf_url' => route('qalam-quotations.pdf', $q),
            'back_url' => self::backUrl($q),
            'autoprint' => false,
        ];
    }

    public static function seller(): array
    {
        if (! class_exists(Business::class) || ! method_exists(Business::class, 'document')) {
            return ['name_ar' => self::siteTitle(), 'name_en' => '', 'cr' => '', 'vat' => '', 'address' => '', 'phone' => '', 'email' => ''];
        }

        $s = Business::current()->document();

        return [
            'name_ar' => $s['name_ar'] !== '' ? $s['name_ar'] : self::siteTitle(),
            'name_en' => $s['name_en'],
            'cr' => $s['cr'],
            'vat' => $s['vat'],
            'address' => Business::documentAddress($s, 'ar'),
            'phone' => $s['phone'],
            'email' => $s['email'],
        ];
    }

    private static function siteTitle(): string
    {
        $title = qalam_setting('general.site_title', config('app.name'));

        return is_array($title) ? (string) reset($title) : (string) $title;
    }

    private static function backUrl(Quotation $q): string
    {
        try {
            return \QalamQuotations\Filament\Resources\Quotations\QuotationResource::getUrl('edit', ['record' => $q]);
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

    public const PRIVATE_DISK = 'local';

    public const PRIVATE_DIR = 'qalam-quotations';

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
