<?php

namespace QalamQuotations;

use QalamQuotations\Filament\Resources\Quotations\QuotationResource;
use QalamQuotations\Models\Quotation;

/** The open quotations card on the Qalam dashboard and the "waiting for a reply" count in its welcome line. */
final class Dashboard
{
    public static function metrics(mixed $metrics): mixed
    {
        if (! is_array($metrics) || ! QuotationResource::canViewAny()) {
            return $metrics;
        }

        $series = [];

        for ($i = 5; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonthsNoOverflow($i);
            $series[] = Quotation::query()->whereBetween('created_at', [$start, $start->copy()->endOfMonth()])->count();
        }

        $open = Quotation::query()->where('status', 'sent')->count();

        $metrics[] = [
            'key' => 'qalam-quotations.open',
            'label' => QuotationResource::t('dashboard_label'),
            'icon' => 'heroicon-o-document-currency-dollar',
            'sort' => 30,
            'value' => $open,
            'series' => $series,
            'delta' => $series[5] - $series[4],
            'url' => QuotationResource::getUrl('index'),
            'attention' => ['count' => $open, 'text' => trans_choice('qalam-quotations::messages.dashboard_waiting', $open, ['count' => $open]), 'tone' => 'warning'],
        ];

        return $metrics;
    }
}
