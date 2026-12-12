<?php

namespace QalamQuotations\Document;

use App\Core\Documents\Pdf as CorePdf;

final class Pdf
{
    public static function render(array $d, string $tempDir): string
    {
        foreach (['logo', 'signature', 'stamp'] as $key) {
            $d[$key] = CorePdf::image($d[$key] ?? null, $tempDir);
        }

        $mpdf = CorePdf::make((string) $d['paper'], $tempDir);

        $mpdf->SetTitle($d['number']);
        $mpdf->SetAuthor($d['seller']['name_en'] ?: $d['seller']['name_ar']);
        $mpdf->SetCreator('Qalam Quotations');
        $mpdf->SetHTMLFooter(Template::footer($d));
        $mpdf->WriteHTML(Template::render($d, 'pdf'));

        return CorePdf::output($mpdf);
    }
}
