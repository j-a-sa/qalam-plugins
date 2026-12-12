<?php

namespace QalamQuotations\Document;

use App\Core\Documents\Text;

final class Template
{
    public static function render(array $d, string $mode = 'pdf'): string
    {
        $e = static fn (mixed $value): string => Text::e($value);
        $nl = static fn (mixed $value): string => Text::lines($value);
        $show = $d['show'];

        ob_start();

        try {
            include dirname(__DIR__, 2).'/resources/views/document.php';
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    public static function footer(array $d): string
    {
        $e = static fn (mixed $value): string => Text::e($value);
        $left = $d['show']['page_numbers'] ? '<span dir="ltr">{PAGENO} / {nbpg}</span>' : '';

        return '<table width="100%" style="font-size:7.5pt;color:#6b7280;border-top:0.3mm solid #e5e7eb"><tr>'
            .'<td style="text-align:right;padding-top:1.5mm">'.$e($d['number']).'</td>'
            .'<td style="text-align:center;padding-top:1.5mm">'.$e($d['footer_line']).'</td>'
            .'<td style="text-align:left;padding-top:1.5mm">'.$left.'</td>'
            .'</tr></table>';
    }
}
