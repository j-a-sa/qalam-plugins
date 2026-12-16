<?php

namespace QalamAbTesting\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use QalamAbTesting\Ab;

class BeaconController
{
    public function view(Request $request): Response
    {
        Ab::view((int) $request->input('test'), (string) $request->input('variant'), (string) $request->input('visitor'));

        return response('', 204)->header('Cache-Control', 'no-store');
    }

    public function convert(Request $request): Response
    {
        Ab::convert((int) $request->input('test'), (string) $request->input('visitor'), 'page');

        return response('', 204)->header('Cache-Control', 'no-store');
    }
}
