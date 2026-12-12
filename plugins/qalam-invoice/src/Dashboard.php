<?php

namespace QalamInvoice;

use QalamInvoice\Filament\Resources\Invoices\InvoiceResource;

/** The "new invoice" button on the Qalam dashboard. */
final class Dashboard
{
    public static function actions(mixed $actions): mixed
    {
        if (! is_array($actions) || ! InvoiceResource::canCreate()) {
            return $actions;
        }

        $actions[] = ['label' => InvoiceResource::t('dashboard_action'), 'icon' => 'heroicon-o-receipt-percent', 'url' => InvoiceResource::getUrl('create'), 'sort' => 30];

        return $actions;
    }
}
