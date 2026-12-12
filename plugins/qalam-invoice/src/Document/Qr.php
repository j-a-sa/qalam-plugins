<?php

namespace QalamInvoice\Document;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class Qr
{
    private static bool $loaded = false;

    public static function svg(string $content, int $size = 260): string
    {
        self::load();
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd()));

        return $writer->writeString($content, 'ISO-8859-1', ErrorCorrectionLevel::M());
    }

    public static function dataUri(string $content): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($content));
    }

    public static function file(string $content, string $dir): string
    {
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $path = rtrim($dir, '/').'/qr-'.hash('sha256', $content).'.svg';

        if (! is_file($path)) {
            file_put_contents($path, self::svg($content));
        }

        return $path;
    }

    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }

        self::$loaded = true;
        $lib = dirname(__DIR__, 2).'/lib';
        $map = [
            'BaconQrCode\\' => $lib.'/bacon-qr-code/',
            'DASPRiD\\Enum\\' => $lib.'/enum/',
        ];

        spl_autoload_register(static function (string $class) use ($map) {
            foreach ($map as $prefix => $base) {
                if (str_starts_with($class, $prefix)) {
                    $file = $base.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

                    if (is_file($file)) {
                        require_once $file;
                    }

                    return;
                }
            }
        });
    }
}
