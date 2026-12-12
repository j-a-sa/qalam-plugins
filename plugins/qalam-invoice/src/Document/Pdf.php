<?php

namespace QalamInvoice\Document;

use App\Core\Documents\Pdf as CorePdf;

final class Pdf
{
    public static function render(array $d, string $tempDir, ?string $xml = null, ?string $xmlName = null): string
    {
        foreach (['logo', 'signature', 'stamp'] as $key) {
            $d[$key] = CorePdf::image($d[$key] ?? null, $tempDir);
        }

        $mpdf = CorePdf::make((string) $d['paper'], $tempDir);

        if ($xml !== null) {
            $file = rtrim($tempDir, '/').'/xml-'.hash('sha256', $xml).'.xml';
            file_put_contents($file, $xml);
            $mpdf->PDFA = true;
            $mpdf->PDFAauto = true;
            $mpdf->PDFAversion = '3-B';
            $mpdf->SetAssociatedFiles([[
                'name' => $xmlName ?: 'invoice.xml',
                'mime' => 'text/xml',
                'description' => 'ZATCA e-invoice XML',
                'AFRelationship' => 'Alternative',
                'path' => $file,
            ]]);
        }

        $mpdf->SetTitle($d['number']);
        $mpdf->SetAuthor($d['seller']['name_en'] ?: $d['seller']['name_ar']);
        $mpdf->SetCreator('Qalam Invoice');
        $mpdf->SetHTMLFooter(Template::footer($d));

        try {
            $mpdf->WriteHTML(Template::render($d, 'pdf'));

            return CorePdf::output($mpdf);
        } finally {
            if (isset($file)) {
                @unlink($file);
            }
        }
    }
}
