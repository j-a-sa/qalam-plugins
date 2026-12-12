<?php

namespace QalamQuotations\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use QalamQuotations\Access;
use QalamQuotations\Document\Builder;
use QalamQuotations\Document\Pdf;
use QalamQuotations\Document\Template;
use QalamQuotations\Models\Quotation;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class QuotationController
{
    public function print(Request $request, int $id): Response
    {
        $quotation = $this->find($request, $id);
        $data = Builder::build($quotation, 'print');
        $data['autoprint'] = $request->boolean('autoprint');

        return response(Template::render($data, 'print'), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function pdf(Request $request, int $id): Response
    {
        $quotation = $this->find($request, $id);
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response(self::binary($quotation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$quotation->filename().'"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function font(string $weight): BinaryFileResponse
    {
        $file = \App\Core\Documents\Pdf::font($weight);

        return response()->file($file, ['Content-Type' => 'font/ttf', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    public static function binary(Quotation $quotation): string
    {
        return Pdf::render(Builder::build($quotation, 'pdf'), storage_path('framework/cache/qalam-quotations'));
    }

    private function find(Request $request, int $id): Quotation
    {
        abort_unless(Access::allowed(), 403);
        $request->attributes->set('qalam.no_cache', true);

        return Quotation::query()->findOrFail($id);
    }
}
