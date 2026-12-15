@php($t = fn ($key, $r = []) => __('qalam-expenses::messages.'.$key, $r))
@php($m = fn ($v) => \QalamExpenses\Expenses::money($v))
@php($r = $this->data())
<x-filament-panels::page>
    <style>
        .qex-bar{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center}
        .qex-bar select{border:1px solid rgba(127,127,127,.35);border-radius:.5rem;padding:.4rem .7rem;background:transparent;min-width:12rem}
        .qex-bar span{opacity:.7;font-size:.85rem}
        .qex-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.8rem}
        .qex-kpi{padding:1rem 1.1rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem}
        .qex-kpi small{display:block;opacity:.7}
        .qex-kpi b{display:block;font-size:1.35rem;margin-top:.2rem}
        .qex-pos{color:#15803d}
        .qex-neg{color:#b91c1c}
        .qex-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem;align-items:start}
        .qex-card{padding:1.1rem 1.2rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem}
        .qex-card h3{margin:0 0 .7rem;font-weight:700}
        .qex-card table{width:100%;border-collapse:collapse;font-size:.88rem}
        .qex-card th,.qex-card td{padding:.45rem .4rem;border-bottom:1px solid rgba(127,127,127,.18);text-align:start}
        .qex-card th{font-weight:600;opacity:.7}
        .qex-card td.n,.qex-card th.n{text-align:end;white-space:nowrap}
        .qex-card tfoot td{font-weight:700;border-bottom:0}
        .qex-empty{opacity:.6;margin:0}
        .qex-note{opacity:.7;font-size:.8rem;margin:.6rem 0 0}
        .qex-scroll{overflow-x:auto}
        @media (max-width:1100px){.qex-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media (max-width:800px){.qex-grid{grid-template-columns:1fr}}
        @media (max-width:420px){.qex-kpis{grid-template-columns:1fr}}
    </style>
    <div class="qex-bar">
        <label for="qex-period" class="sr-only">{{ $t('period') }}</label>
        <select id="qex-period" wire:model.live="period">
            @foreach (\QalamExpenses\Expenses::periods() as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </select>
        <span>{{ $t('period_value', ['from' => $r['from'], 'to' => $r['to']]) }}</span>
    </div>
    <div class="qex-kpis">
        <div class="qex-kpi"><small>{{ $t('income_total') }}</small><b class="qex-pos">{{ $m($r['income_total']) }}</b></div>
        <div class="qex-kpi"><small>{{ $t('expense_total') }}</small><b class="qex-neg">{{ $m($r['expense_total']) }}</b></div>
        <div class="qex-kpi"><small>{{ $t('profit') }}</small><b class="{{ $r['profit'] < 0 ? 'qex-neg' : 'qex-pos' }}">{{ $m($r['profit']) }}</b></div>
        <div class="qex-kpi"><small>{{ $t('vat_due') }}</small><b>{{ $m($r['vat_due']) }}</b></div>
    </div>
    <div class="qex-grid">
        <div class="qex-card">
            <h3>{{ $t('income') }}</h3>
            @if ($r['income'] === [] && $r['sources'] === [])
                <p class="qex-empty">{{ $t('nothing') }}</p>
            @else
                <div class="qex-scroll"><table>
                    <thead><tr><th>{{ $t('category') }}</th><th class="n">{{ $t('amount') }}</th><th class="n">{{ $t('vat') }}</th></tr></thead>
                    <tbody>
                        @foreach ($r['sources'] as $row)<tr><td>{{ $row['name'] }} <small style="opacity:.6">({{ $row['count'] }})</small></td><td class="n">{{ $m($row['amount']) }}</td><td class="n">{{ $m($row['vat']) }}</td></tr>@endforeach
                        @foreach ($r['income'] as $row)<tr><td>{{ $row['name'] }}</td><td class="n">{{ $m($row['amount']) }}</td><td class="n">{{ $m($row['vat']) }}</td></tr>@endforeach
                    </tbody>
                    <tfoot><tr><td>{{ $t('total') }}</td><td class="n">{{ $m($r['income_total']) }}</td><td class="n">{{ $m($r['vat_out']) }}</td></tr></tfoot>
                </table></div>
            @endif
        </div>
        <div class="qex-card">
            <h3>{{ $t('expenses') }}</h3>
            @if ($r['expenses'] === [])
                <p class="qex-empty">{{ $t('nothing') }}</p>
            @else
                <div class="qex-scroll"><table>
                    <thead><tr><th>{{ $t('category') }}</th><th class="n">{{ $t('amount') }}</th><th class="n">{{ $t('vat') }}</th></tr></thead>
                    <tbody>
                        @foreach ($r['expenses'] as $row)<tr><td>{{ $row['name'] }}</td><td class="n">{{ $m($row['amount']) }}</td><td class="n">{{ $m($row['vat']) }}</td></tr>@endforeach
                    </tbody>
                    <tfoot><tr><td>{{ $t('total') }}</td><td class="n">{{ $m($r['expense_total']) }}</td><td class="n">{{ $m($r['vat_in']) }}</td></tr></tfoot>
                </table></div>
            @endif
        </div>
        <div class="qex-card">
            <h3>{{ $t('vat_summary') }}</h3>
            <div class="qex-scroll"><table>
                <tbody>
                    <tr><td>{{ $t('vat_out') }}</td><td class="n">{{ $m($r['vat_out']) }}</td></tr>
                    <tr><td>{{ $t('vat_in') }}</td><td class="n">{{ $m($r['vat_in']) }}</td></tr>
                </tbody>
                <tfoot><tr><td>{{ $t('vat_due') }}</td><td class="n">{{ $m($r['vat_due']) }}</td></tr></tfoot>
            </table></div>
            <p class="qex-note">{{ $t('vat_note') }}</p>
        </div>
        <div class="qex-card">
            <h3>{{ $t('balances') }}</h3>
            @php($accounts = $this->accounts())
            @if ($accounts === [])
                <p class="qex-empty">{{ $t('no_accounts') }}</p>
            @else
                <div class="qex-scroll"><table>
                    <tbody>
                        @foreach ($accounts as $account)<tr><td>{{ $account['name'] }}</td><td class="n {{ $account['balance'] < 0 ? 'qex-neg' : '' }}">{{ $m($account['balance']) }}</td></tr>@endforeach
                    </tbody>
                </table></div>
                <p class="qex-note">{{ $t('balances_note', ['date' => $r['to']]) }}</p>
            @endif
        </div>
    </div>
</x-filament-panels::page>
