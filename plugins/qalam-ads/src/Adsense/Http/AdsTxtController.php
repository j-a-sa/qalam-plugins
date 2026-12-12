<?php

namespace QalamAds\Adsense\Http;

use QalamAds\Adsense\Config;
use Symfony\Component\HttpFoundation\Response;

class AdsTxtController
{
    public function __invoke(): Response
    {
        $config = Config::get();
        $lines = [];

        if ($config['ads_txt'] && ($publisher = Config::publisher())) {
            $lines[] = 'google.com, '.$publisher.', DIRECT, f08c47fec0942fa0';
        }

        foreach (preg_split('/\r?\n/', (string) $config['ads_txt_extra']) as $line) {
            $line = trim(strip_tags($line));

            if ($line !== '') {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            abort(404);
        }

        return response(implode("\n", array_unique($lines))."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
