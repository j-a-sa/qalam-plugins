<?php

namespace QalamForms;

use QalamForms\Filament\Resources\Forms\FormResource;
use QalamForms\Models\Submission;

/** The form messages card on the Qalam dashboard and the "new messages" count in its welcome line. */
final class Dashboard
{
    public static function metrics(mixed $metrics): mixed
    {
        if (! is_array($metrics) || ! FormResource::canViewAny()) {
            return $metrics;
        }

        $series = [];

        for ($i = 5; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonthsNoOverflow($i);
            $series[] = Submission::query()->whereBetween('created_at', [$start, $start->copy()->endOfMonth()])->count();
        }

        $unread = Submission::query()->whereNull('read_at')->count();

        $metrics[] = [
            'key' => 'qalam-forms.messages',
            'label' => __('qalam-forms::messages.dashboard_label'),
            'icon' => 'heroicon-o-envelope',
            'sort' => 40,
            'value' => $series[5],
            'series' => $series,
            'delta' => $series[5] - $series[4],
            'url' => FormResource::getUrl('index'),
            'attention' => ['count' => $unread, 'text' => trans_choice('qalam-forms::messages.dashboard_new', $unread, ['count' => $unread]), 'tone' => 'tint'],
        ];

        return $metrics;
    }
}
