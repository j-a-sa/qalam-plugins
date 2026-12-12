<table style="width:100%;border-collapse:collapse;font-size:.9rem">
    <thead>
        <tr>
            <th style="text-align:start;padding:.45rem;border-bottom:1px solid rgba(127,127,127,.3)">#</th>
            <th style="text-align:start;padding:.45rem;border-bottom:1px solid rgba(127,127,127,.3)">{{ __('qalam-newsletter::messages.subject') }}</th>
            <th style="text-align:start;padding:.45rem;border-bottom:1px solid rgba(127,127,127,.3)">{{ __('qalam-newsletter::messages.delay') }}</th>
            <th style="text-align:start;padding:.45rem;border-bottom:1px solid rgba(127,127,127,.3)">{{ __('qalam-newsletter::messages.progress') }}</th>
            <th style="text-align:start;padding:.45rem;border-bottom:1px solid rgba(127,127,127,.3)">{{ __('qalam-newsletter::messages.open_rate') }}</th>
            <th style="text-align:start;padding:.45rem;border-bottom:1px solid rgba(127,127,127,.3)">{{ __('qalam-newsletter::messages.click_rate') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($steps as $i => $step)
            @php($stats = $step->stats())
            <tr>
                <td style="padding:.45rem">{{ $i + 1 }}</td>
                <td style="padding:.45rem">{{ $step->subject }}</td>
                <td style="padding:.45rem">{{ $step->delayLabel() }}</td>
                <td style="padding:.45rem">{{ $step->sent_count }}@if ($step->failed_count > 0) ({{ __('qalam-newsletter::messages.failed', ['count' => $step->failed_count]) }})@endif</td>
                <td style="padding:.45rem">{{ $stats['open_rate'] === null ? '—' : $stats['open_rate'].'%' }}</td>
                <td style="padding:.45rem">{{ $stats['click_rate'] === null ? '—' : $stats['click_rate'].'%' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" style="padding:.45rem">—</td></tr>
        @endforelse
    </tbody>
</table>
<p style="margin:.8rem 0 0;font-size:.85rem;opacity:.75">{{ __('qalam-newsletter::messages.automation_people', ['active' => $active, 'done' => $done, 'stopped' => $stopped]) }}</p>
