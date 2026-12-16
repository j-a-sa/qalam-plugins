@php($t = fn ($key, $r = []) => __('qalam-inventory::messages.'.$key, $r))
@php($item = $this->record)
<x-filament-panels::page>
    <style>
        .qinv{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1rem;align-items:start}
        .qinv-card{padding:1.1rem 1.2rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem}
        .qinv-card h3{margin:0 0 .7rem;font-weight:700}
        .qinv-total{font-size:1.8rem;font-weight:800;line-height:1.1}
        .qinv-low{color:#b91c1c}
        .qinv table{width:100%;border-collapse:collapse;font-size:.88rem}
        .qinv th,.qinv td{padding:.45rem .4rem;border-bottom:1px solid rgba(127,127,127,.18);text-align:start;vertical-align:top}
        .qinv th{font-weight:600;opacity:.7}
        .qinv-plus{color:#15803d;font-weight:700}
        .qinv-minus{color:#b91c1c;font-weight:700}
        .qinv-tag{font-size:.72rem;padding:.05rem .45rem;border-radius:1rem;background:rgba(59,130,246,.14);margin-inline-start:.3rem}
        .qinv-scroll{overflow-x:auto}
        .qinv dl{display:grid;grid-template-columns:auto 1fr;gap:.3rem .8rem;margin:.8rem 0 0;font-size:.88rem}
        .qinv dt{opacity:.65}
        .qinv dd{margin:0}
        @media (max-width:900px){.qinv{grid-template-columns:1fr}}
    </style>
    <div class="qinv">
        <div style="display:grid;gap:1rem">
            <div class="qinv-card">
                <h3>{{ $t('in_stock') }}</h3>
                <div class="qinv-total {{ $item->isLow() ? 'qinv-low' : '' }}">{{ $item->total() }} <small style="font-size:.9rem;font-weight:400">{{ $item->unit }}</small></div>
                @if ($item->isLow())<p class="qinv-low" style="margin:.3rem 0 0">{{ $t('low_note', ['level' => $item->reorder_level]) }}</p>@endif
                <dl>
                    @if ($item->sku)<dt>{{ $t('sku') }}</dt><dd dir="ltr">{{ $item->sku }}</dd>@endif
                    <dt>{{ $t('cost') }}</dt><dd>{{ \QalamInventory\Inventory::money((float) $item->cost) }}</dd>
                    <dt>{{ $t('reorder_level') }}</dt><dd>{{ $item->reorder_level }}</dd>
                    @if ($item->supplier)<dt>{{ $t('supplier') }}</dt><dd>{{ $item->supplier->name }}</dd>@endif
                    @if ($item->linked())<dt>{{ $t('store') }}</dt><dd>{{ $t('linked_note') }}</dd>@endif
                </dl>
            </div>
            <div class="qinv-card">
                <h3>{{ $t('by_warehouse') }}</h3>
                <table>
                    <tbody>
                        @foreach ($this->levels() as $level)
                            <tr><td>{{ $level['warehouse']->name }}@if ($level['warehouse']->is_online && $item->linked())<span class="qinv-tag">{{ $t('store') }}</span>@endif</td><td style="text-align:end;font-weight:700">{{ $level['quantity'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="qinv-card">
            <h3>{{ $t('movements') }}</h3>
            @php($movements = $this->movements())
            @if ($movements->isEmpty())
                <p style="opacity:.65;margin:0">{{ $t('no_movements') }}</p>
            @else
                <div class="qinv-scroll">
                    <table>
                        <thead><tr><th>{{ $t('date') }}</th><th>{{ $t('kind') }}</th><th>{{ $t('warehouse') }}</th><th>{{ $t('change') }}</th><th>{{ $t('balance') }}</th><th>{{ $t('reference') }}</th></tr></thead>
                        <tbody>
                            @foreach ($movements as $m)
                                <tr>
                                    <td>{{ qalam_admin_date($m->created_at) }}</td>
                                    <td>{{ $t('kind_'.$m->kind) }}@if ($m->note)<div style="opacity:.65;font-size:.8rem">{{ $m->note }}</div>@endif</td>
                                    <td>{{ $m->warehouse?->name }}</td>
                                    <td class="{{ $m->change > 0 ? 'qinv-plus' : 'qinv-minus' }}" dir="ltr">{{ $m->change > 0 ? '+' : '' }}{{ $m->change }}</td>
                                    <td>{{ $m->balance }}</td>
                                    <td dir="ltr">{{ $m->reference ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
