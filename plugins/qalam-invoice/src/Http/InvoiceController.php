<?php

namespace QalamInvoice\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use QalamInvoice\Access;
use QalamInvoice\Document\Builder;
use QalamInvoice\Document\Pdf;
use QalamInvoice\Document\Template;
use QalamInvoice\Models\Invoice;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InvoiceController
{
    private const HEADERS = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function print(Request $request, int $id): Response
    {
        $invoice = $this->find($request, $id);
        $data = Builder::build($invoice, 'print');
        $data['autoprint'] = $request->boolean('autoprint');

        return response(Template::render($data, 'print'), 200, ['Content-Type' => 'text/html; charset=UTF-8'] + self::HEADERS);
    }

    public function pdf(Request $request, int $id): Response
    {
        $invoice = $this->find($request, $id);
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response(self::binary($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$invoice->filename().'"',
        ] + self::HEADERS);
    }

    public function xml(Request $request, int $id): Response
    {
        $invoice = $this->find($request, $id);
        abort_if(blank($invoice->xml), 404);

        return response((string) $invoice->xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$invoice->filename('xml').'"',
        ] + self::HEADERS);
    }

    public function shared(Request $request, string $token): Response
    {
        $request->attributes->set('qalam.no_cache', true);
        $request->attributes->set('qalam.sensitive', true);
        $invoice = Invoice::query()->where('public_token', $token)->where('status', 'issued')->first();
        abort_unless($invoice && \QalamInvoice\Mailer::shareable($invoice), 404);

        $pdf = base64_decode((string) \Illuminate\Support\Facades\Cache::remember(
            'qalam-invoice:shared:'.$invoice->id.':'.$invoice->updated_at?->timestamp,
            now()->addHour(),
            fn () => base64_encode(self::binary($invoice)),
        ));

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$invoice->filename().'"',
            'Referrer-Policy' => 'no-referrer',
        ] + self::HEADERS);
    }

    public function font(string $weight): BinaryFileResponse
    {
        $file = \App\Core\Documents\Pdf::font($weight);

        return response()->file($file, ['Content-Type' => 'font/ttf', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    public static function binary(Invoice $invoice): string
    {
        $xml = $invoice->isIssued() && $invoice->mode === 'phase2' && filled($invoice->xml) ? (string) $invoice->xml : null;

        return Pdf::render(Builder::build($invoice, 'pdf'), storage_path('framework/cache/qalam-invoice'), $xml, $invoice->filename('xml'));
    }

    private function find(Request $request, int $id): Invoice
    {
        abort_unless(Access::allowed(), 403);
        $request->attributes->set('qalam.no_cache', true);

        return Invoice::query()->findOrFail($id);
    }
}
