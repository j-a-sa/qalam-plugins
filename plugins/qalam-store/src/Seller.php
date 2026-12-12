<?php

namespace QalamStore;

use QalamSaudiBusiness\Business;

/** The seller named on order receipts and in the ZATCA QR code, from Qalam Business. */
final class Seller
{
    public static function details(Plugin $plugin): array
    {
        if (! class_exists(Business::class)) {
            $title = qalam_setting('general.site_title', config('app.name'));

            return ['name' => is_array($title) ? (string) reset($title) : (string) $title, 'vat' => ''];
        }

        $seller = Business::current()->document();

        return ['name' => Business::documentName($seller, 'ar'), 'vat' => $seller['vat']];
    }
}
