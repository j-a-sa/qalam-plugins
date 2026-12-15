@php($t = fn ($key, $r = []) => __('qalam-inventory::messages.'.$key, $r))
@php($order = $this->record)
<x-filament-panels::page>
    <style>
        .qpo{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:1rem;align-items:start}
        .qpo-card{padding:1.1rem 1.2rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem}
        .qpo-card h3{margin:0 0 .7rem;font-weight:700}
        .qpo table{width:100%;border-collapse:collapse;font-size:.88rem}
        .qpo th,.qpo td{padding:.5rem .4rem;border-bottom:1px solid rgba(127,127,127,.18);text-align:start}
        .qpo th{font-weight:600;opacity:.7}
        .qpo-done{color:#15803d;font-weight:700}
        .qpo-scroll{overflow-x:auto}
        .qpo dl{display:grid;grid-template-columns:auto 1fr;gap:.35rem .8rem;margin:0;font-size:.9rem}
        .qpo dt{opacity:.65}
        .qpo dd{margin:0}
        .qpo-total{font-size:1.3rem;font-weight:800;text-align:end;margin-top:.8rem}
        @media (max-width:900px){.qpo{grid-template-columns:1fr}}
    </style>
    <div class="qpo">
        <div class="qpo-card">
            <h3>{{ $t('lines') }}</h3>
            <div class="qpo-scroll">
                <table>
                    <thead><tr><th>{{ $t('item') }}</th><th>{{ $t('quantity') }}</th><th>{{ $t('received') }}</th><th>{{ $t('unit_cost') }}</th><th>{{ $t('line_total') }}</th></tr></thead>
                    <tbody>
                        @foreach ($this->lines() as $line)
                            <tr>
                                <td>{{ $line->item?->name }}@if ($line->item?->sku)<div style="opacity:.6;font-size:.8rem" dir="ltr">{{ $line->item->sku }}</div>@endif</td>
                                <td>{{ $line->quantity }}</td>
                                <td class="{{ $line->remaining() === 0 ? 'qpo-done' : '' }}">{{ $line->received }}</td>
                                <td>{{ number_format((float) $line->unit_cost, 2) }}</td>
                                <td>{{ number_format($line->quantity * (float) $line->unit_cost, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="qpo-total">{{ $t('total') }}: {{ \QalamInventory\Inventory::money((float) $order->total) }}</div>
        </div>
        <div class="qpo-card">
            <h3>{{ $t('details') }}</h3>
            <dl>
                <dt>{{ $t('status') }}</dt><dd>{{ $t('po_'.$order->status) }}</dd>
                <dt>{{ $t('supplier') }}</dt><dd>{{ $order->supplier?->name }}@if ($order->supplier?->email)<div dir="ltr" style="opacity:.7">{{ $order->supplier->email }}</div>@endif</dd>
                <dt>{{ $t('receive_into') }}</dt><dd>{{ $order->warehouse?->name }}</dd>
                <dt>{{ $t('order_date') }}</dt><dd>{{ qalam_admin_date($order->order_date, false) }}</dd>
                @if ($order->expected_date)<dt>{{ $t('expected_date') }}</dt><dd>{{ qalam_admin_date($order->expected_date, false) }}</dd>@endif
                @if ($order->ordered_at)<dt>{{ $t('ordered_at') }}</dt><dd>{{ qalam_admin_date($order->ordered_at) }}</dd>@endif
                @if ($order->received_at)<dt>{{ $t('received_at') }}</dt><dd>{{ qalam_admin_date($order->received_at) }}</dd>@endif
                @if ($order->notes)<dt>{{ $t('notes') }}</dt><dd>{{ $order->notes }}</dd>@endif
            </dl>
        </div>
    </div>
</x-filament-panels::page>
