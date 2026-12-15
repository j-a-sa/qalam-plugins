@php($t = fn ($key, $r = []) => __('qalam-ab-testing::messages.'.$key, $r))
@php($test = $this->record)
@php($r = $this->results())
@php($pct = fn ($v) => number_format($v * 100, 1).'%')
<x-filament-panels::page>
    <style>
        .qab{display:grid;gap:1rem}
        .qab-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem}
        .qab-card{padding:1.1rem 1.2rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem}
        .qab-card h3{margin:0 0 .2rem;font-weight:700;display:flex;gap:.5rem;align-items:center;flex-wrap:wrap}
        .qab-path{font-size:.82rem;opacity:.7;word-break:break-all}
        .qab-path a{text-decoration:underline}
        .qab-rate{font-size:2rem;font-weight:800;margin:.6rem 0 .2rem}
        .qab-sub{font-size:.88rem;opacity:.75}
        .qab-bar{height:.5rem;border-radius:1rem;background:rgba(127,127,127,.18);overflow:hidden;margin-top:.7rem}
        .qab-bar span{display:block;height:100%;background:#3b82f6}
        .qab-lead{border-color:#16a34a;box-shadow:0 0 0 1px #16a34a inset}
        .qab-lead .qab-bar span{background:#16a34a}
        .qab-tag{font-size:.72rem;font-weight:600;padding:.1rem .5rem;border-radius:1rem;background:rgba(22,163,74,.15);color:#15803d}
        .qab-verdict{padding:1rem 1.2rem;border-radius:.8rem;background:rgba(59,130,246,.08)}
        .qab-verdict strong{display:block;margin-bottom:.25rem}
        .qab-stats{display:flex;gap:1.5rem;flex-wrap:wrap;margin-top:.6rem;font-size:.9rem}
        .qab-stats b{display:block;font-size:1.15rem}
        .qab dl{display:grid;grid-template-columns:auto 1fr;gap:.35rem .8rem;margin:0;font-size:.9rem}
        .qab dt{opacity:.65}
        .qab dd{margin:0;word-break:break-all}
        @media (max-width:700px){.qab-grid{grid-template-columns:1fr}.qab-rate{font-size:1.6rem}}
    </style>
    <div class="qab">
        <div class="qab-verdict">
            @if ($test->winner)
                <strong>{{ $t('winner_is', ['variant' => $t('variant_'.$test->winner)]) }}</strong>
            @endif
            @if ($r['a']['visitors'] + $r['b']['visitors'] === 0)
                <strong>{{ $test->status === 'running' ? $t('verdict_waiting') : $t('verdict_draft') }}</strong>
            @elseif ($r['significant'])
                <strong>{{ $t('verdict_significant', ['variant' => $t('variant_'.$r['leader']), 'confidence' => $pct($r['confidence'])]) }}</strong>
            @elseif (! $r['enough'])
                <strong>{{ $t('verdict_more_data') }}</strong>
            @else
                <strong>{{ $t('verdict_unclear') }}</strong>
            @endif
            <div class="qab-stats">
                <div>{{ $t('uplift') }}<b dir="ltr">{{ $r['uplift'] === null ? '—' : ($r['uplift'] >= 0 ? '+' : '').number_format($r['uplift'] * 100, 1).'%' }}</b></div>
                <div>{{ $t('confidence') }}<b>{{ $r['confidence'] === null ? '—' : $pct($r['confidence']) }}</b></div>
                <div>{{ $t('status') }}<b>{{ $t('status_'.$test->status) }}</b></div>
            </div>
        </div>
        <div class="qab-grid">
            @foreach (['a' => $test->page_path, 'b' => $test->variant_path] as $variant => $path)
                @php($v = $r[$variant])
                <div class="qab-card {{ $r['leader'] === $variant && $r['significant'] ? 'qab-lead' : '' }}">
                    <h3>{{ $t('variant_'.$variant) }}@if ($r['leader'] === $variant && $r['significant'])<span class="qab-tag">{{ $t('leading') }}</span>@endif</h3>
                    <div class="qab-path" dir="ltr"><a href="{{ url($path) }}" target="_blank" rel="noopener">{{ $path }}</a></div>
                    <div class="qab-rate">{{ $pct($v['rate']) }}</div>
                    <div class="qab-sub">{{ $t('conversions_of', ['conversions' => number_format($v['conversions']), 'visitors' => number_format($v['visitors'])]) }}</div>
                    <div class="qab-bar"><span style="width:{{ min(100, round($v['rate'] * 100, 1)) }}%"></span></div>
                </div>
            @endforeach
        </div>
        <div class="qab-card">
            <dl>
                <dt>{{ $t('goal') }}</dt><dd>{{ $t('goal_'.$test->goal_type) }}@if ($test->goal_path) <span dir="ltr">{{ $test->goal_path }}</span>@endif</dd>
                <dt>{{ $t('split') }}</dt><dd>{{ $t('split_value', ['a' => 100 - $test->split, 'b' => $test->split]) }}</dd>
                @if ($test->started_at)<dt>{{ $t('started_at') }}</dt><dd>{{ qalam_admin_date($test->started_at) }}</dd>@endif
                @if ($test->ended_at)<dt>{{ $t('ended_at') }}</dt><dd>{{ qalam_admin_date($test->ended_at) }}</dd>@endif
                @if ($test->notes)<dt>{{ $t('notes') }}</dt><dd>{{ $test->notes }}</dd>@endif
            </dl>
            <p class="qab-sub" style="margin:.8rem 0 0">{{ $t('how_it_counts') }}</p>
        </div>
    </div>
</x-filament-panels::page>
