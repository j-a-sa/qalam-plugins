@php
    use QalamAnalytics\Insights\Chart;
    $t = fn ($k, $r = []) => __('qalam-analytics::insights.'.$k, $r);
    $grade = fn ($s) => $s >= 90 ? '#0c8a4a' : ($s >= 50 ? '#c27c0e' : '#c0392b');
@endphp
<x-filament-panels::page>
    <style>
        .qi-grid{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}
        .qi-stat{padding:1rem;border-radius:.75rem;background:rgba(127,127,127,.06)}
        .qi-stat b{display:block;font-size:1.6rem;font-weight:700;line-height:1.2;font-variant-numeric:tabular-nums}
        .qi-stat span{font-size:.8rem;opacity:.7}
        .qi-chart{width:100%;height:150px;display:block;margin-top:1rem}
        .qi-legend{display:flex;gap:1rem;font-size:.8rem;opacity:.8;margin-top:.5rem}
        .qi-legend i{display:inline-block;width:.75rem;height:.2rem;border-radius:2px;vertical-align:middle;margin-inline-end:.35rem}
        .qi-cols{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));margin-top:1rem}
        .qi-table{width:100%;font-size:.85rem;border-collapse:collapse}
        .qi-table th{text-align:start;font-weight:600;opacity:.7;padding:.4rem .25rem;border-bottom:1px solid rgba(127,127,127,.2)}
        .qi-table td{padding:.4rem .25rem;border-bottom:1px solid rgba(127,127,127,.1);font-variant-numeric:tabular-nums}
        .qi-table td:first-child{max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .qi-range{display:inline-flex;border-radius:.5rem;overflow:hidden;border:1px solid rgba(127,127,127,.25)}
        .qi-range button{padding:.35rem .9rem;font-size:.85rem}
        .qi-range button[aria-pressed=true]{background:rgba(127,127,127,.15);font-weight:600}
        .qi-error{padding:.75rem 1rem;border-radius:.5rem;background:rgba(192,57,43,.08);color:#c0392b;font-size:.85rem}
        .qi-score{width:84px;height:84px;border-radius:50%;display:grid;place-items:center;font-size:1.6rem;font-weight:700;border:6px solid}
        .qi-speed{display:flex;gap:1.5rem;align-items:center;flex-wrap:wrap}
        .qi-muted{opacity:.65;font-size:.85rem}
    </style>

    @if (! $connected)
        <x-filament::section>
            <x-slot name="heading">{{ $t('connect_title') }}</x-slot>
            <ol style="list-style:decimal;padding-inline-start:1.25rem;line-height:2">
                @foreach (range(1, 5) as $i)
                    <li>{{ $t('step'.$i) }}</li>
                @endforeach
            </ol>
        </x-filament::section>
    @else
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
            <span class="qi-muted">{{ $t('connected_as') }} <span dir="ltr">{{ $email }}</span></span>
            <div class="qi-range" role="group">
                @foreach ($ranges as $range)
                    <button type="button" wire:click="setDays({{ $range }})" aria-pressed="{{ $days === $range ? 'true' : 'false' }}">{{ $t('days', ['n' => $range]) }}</button>
                @endforeach
            </div>
        </div>

        <x-filament::section>
            <x-slot name="heading">Search Console</x-slot>
            @if ($search === null)
                <p class="qi-muted">{{ $t('no_site') }}</p>
            @elseif ($search['error'])
                <div class="qi-error">{{ $search['error'] }}</div>
            @else
                @php $s = $search['data']; @endphp
                <div class="qi-grid">
                    <div class="qi-stat"><span>{{ $t('clicks') }}</span><b>{{ Chart::number($s['clicks']) }}</b></div>
                    <div class="qi-stat"><span>{{ $t('impressions') }}</span><b>{{ Chart::number($s['impressions']) }}</b></div>
                    <div class="qi-stat"><span>{{ $t('ctr') }}</span><b>{{ $s['ctr'] }}%</b></div>
                    <div class="qi-stat"><span>{{ $t('position') }}</span><b>{{ $s['position'] }}</b></div>
                </div>
                @if (count($s['daily']) > 1)
                    <svg class="qi-chart" viewBox="0 0 {{ Chart::WIDTH }} {{ Chart::HEIGHT }}" preserveAspectRatio="none" role="img" aria-label="{{ $t('clicks') }}">
                        <polyline points="{{ Chart::points(array_column($s['daily'], 'impressions')) }}" fill="none" stroke="#8e44ad" stroke-width="1.5" vector-effect="non-scaling-stroke" opacity=".6"/>
                        <polygon points="{{ Chart::area(array_column($s['daily'], 'clicks')) }}" fill="#2563eb" opacity=".08"/>
                        <polyline points="{{ Chart::points(array_column($s['daily'], 'clicks')) }}" fill="none" stroke="#2563eb" stroke-width="2" vector-effect="non-scaling-stroke"/>
                    </svg>
                    <div class="qi-legend"><span><i style="background:#2563eb"></i>{{ $t('clicks') }}</span><span><i style="background:#8e44ad"></i>{{ $t('impressions') }}</span><span dir="ltr">{{ $s['start'] }} → {{ $s['end'] }}</span></div>
                @endif
                <div class="qi-cols">
                    @foreach (['queries' => 'top_queries', 'pages' => 'top_pages'] as $key => $label)
                        <div>
                            <h3 style="font-weight:600;margin-bottom:.5rem">{{ $t($label) }}</h3>
                            <table class="qi-table">
                                <thead><tr><th></th><th>{{ $t('clicks') }}</th><th>{{ $t('impressions') }}</th><th>{{ $t('position') }}</th></tr></thead>
                                <tbody>
                                    @forelse ($s[$key] as $row)
                                        <tr><td title="{{ $row['key'] }}" @if ($key === 'pages') dir="ltr" @endif>{{ $key === 'pages' ? (parse_url($row['key'], PHP_URL_PATH) ?: '/') : $row['key'] }}</td><td>{{ $row['clicks'] }}</td><td>{{ $row['impressions'] }}</td><td>{{ $row['position'] }}</td></tr>
                                    @empty
                                        <tr><td colspan="4" class="qi-muted">{{ $t('no_data') }}</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Google Analytics 4</x-slot>
            @if ($analytics === null)
                <p class="qi-muted">{{ $t('no_property') }}</p>
            @elseif ($analytics['error'])
                <div class="qi-error">{{ $analytics['error'] }}</div>
            @else
                @php $a = $analytics['data']; @endphp
                <div class="qi-grid">
                    <div class="qi-stat"><span>{{ $t('users') }}</span><b>{{ Chart::number($a['users']) }}</b></div>
                    <div class="qi-stat"><span>{{ $t('sessions') }}</span><b>{{ Chart::number($a['sessions']) }}</b></div>
                    <div class="qi-stat"><span>{{ $t('views') }}</span><b>{{ Chart::number($a['views']) }}</b></div>
                    <div class="qi-stat"><span>{{ $t('duration') }}</span><b dir="ltr">{{ Chart::duration($a['duration']) }}</b></div>
                </div>
                @if (count($a['daily']) > 1)
                    @php $max = max(array_merge(array_column($a['daily'], 'views'), [1])); @endphp
                    <svg class="qi-chart" viewBox="0 0 {{ Chart::WIDTH }} {{ Chart::HEIGHT }}" preserveAspectRatio="none" role="img" aria-label="{{ $t('users') }}">
                        <polyline points="{{ Chart::points(array_column($a['daily'], 'views'), $max) }}" fill="none" stroke="#0f766e" stroke-width="1.5" vector-effect="non-scaling-stroke" opacity=".6"/>
                        <polygon points="{{ Chart::area(array_column($a['daily'], 'users'), $max) }}" fill="#ea580c" opacity=".08"/>
                        <polyline points="{{ Chart::points(array_column($a['daily'], 'users'), $max) }}" fill="none" stroke="#ea580c" stroke-width="2" vector-effect="non-scaling-stroke"/>
                    </svg>
                    <div class="qi-legend"><span><i style="background:#ea580c"></i>{{ $t('users') }}</span><span><i style="background:#0f766e"></i>{{ $t('views') }}</span></div>
                @endif
                <div class="qi-cols">
                    @foreach (['pages' => ['top_pages', 'views'], 'sources' => ['top_sources', 'sessions'], 'countries' => ['top_countries', 'users']] as $key => [$label, $metric])
                        <div>
                            <h3 style="font-weight:600;margin-bottom:.5rem">{{ $t($label) }}</h3>
                            <table class="qi-table">
                                <thead><tr><th></th><th>{{ $t($metric) }}</th></tr></thead>
                                <tbody>
                                    @forelse ($a[$key] as $row)
                                        <tr><td title="{{ $row['key'] }}" @if ($key === 'pages') dir="ltr" @endif>{{ $row['key'] }}</td><td>{{ number_format($row['value']) }}</td></tr>
                                    @empty
                                        <tr><td colspan="2" class="qi-muted">{{ $t('no_data') }}</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">PageSpeed</x-slot>
        @if ($speed === [])
            <p class="qi-muted">{{ $t('no_pagespeed') }}</p>
        @else
            <div class="qi-cols" style="margin-top:0">
                @foreach ($speed as $strategy => $p)
                    <div class="qi-speed">
                        <div class="qi-score" style="border-color:{{ $grade($p['score']) }};color:{{ $grade($p['score']) }}">{{ $p['score'] }}</div>
                        <div>
                            <div style="font-weight:600">{{ $t($strategy) }}</div>
                            <div class="qi-muted" dir="ltr" style="text-align:start">{{ $p['url'] }}</div>
                            <table class="qi-table" style="margin-top:.5rem">
                                @foreach ($p['metrics'] as $name => $m)
                                    <tr><td>{{ $t('metrics.'.$name) }}</td><td dir="ltr" style="color:{{ $m['score'] === null ? 'inherit' : $grade($m['score'] * 100) }}">{{ $m['value'] }}</td></tr>
                                @endforeach
                                @foreach ($p['field'] as $name => $category)
                                    <tr><td>{{ $t('field.'.$name) }}</td><td>{{ $t('categories.'.$category) }}</td></tr>
                                @endforeach
                            </table>
                            <div class="qi-muted" style="margin-top:.25rem">{{ \Illuminate\Support\Carbon::parse($p['checked_at'])->diffForHumans() }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
