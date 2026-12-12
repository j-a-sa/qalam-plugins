<?php

namespace QalamStore\Shipping;

use Illuminate\Http\Request;
use QalamStore\Models\Order;
use Symfony\Component\HttpFoundation\Response;

/** Streams a shipment label from the carrier to signed-in staff; the PDF is never written to disk. */
class LabelController
{
    public function __invoke(Request $request, int $order): Response
    {
        abort_unless(auth()->user()?->can('sales.manage'), 403);
        $request->attributes->set('qalam.no_cache', true);
        $record = Order::query()->findOrFail($order);

        try {
            $pdf = Shipments::label($record);
        } catch (CarrierException $e) {
            return response(e($e->getMessage()), 502, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="label-'.$record->tracking_number.'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
