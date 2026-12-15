@php($t = fn ($key, $r = []) => __('qalam-portal::messages.'.$key, $r))
<div class="qp">
    <style>
        .qp{display:grid;gap:1.4rem}
        .qp-top{display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap}
        .qp-hello{margin:0;opacity:.8}
        .qp-note{padding:.9rem 1rem;border-radius:.7rem;background:rgba(127,127,127,.1)}
        .qp-tabs{display:flex;gap:.5rem;flex-wrap:wrap}
        .qp-tabs a{padding:.4rem .9rem;border-radius:2rem;border:1px solid var(--q-border,rgba(0,0,0,.15));text-decoration:none;color:inherit;font-size:.9rem}
        .qp-tabs a span{opacity:.6;margin-inline-start:.3rem}
        .qp-section{display:grid;gap:.7rem;scroll-margin-top:5rem}
        .qp-section h2{margin:0;font-size:1.2rem}
        .qp-empty{margin:0;opacity:.65}
        .qp-list{display:grid;gap:.6rem;list-style:none;margin:0;padding:0}
        .qp-item{display:grid;grid-template-columns:1fr auto;gap:.3rem 1rem;align-items:center;padding:.85rem 1rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.8rem}
        .qp-item strong{overflow-wrap:anywhere}
        .qp-sub{display:flex;gap:.5rem;flex-wrap:wrap;font-size:.85rem;opacity:.75}
        .qp-badge{padding:.1rem .55rem;border-radius:1rem;background:rgba(127,127,127,.14);font-size:.8rem}
        .qp-badge.qp-signed,.qp-badge.qp-accepted,.qp-badge.qp-issued{background:#ecfdf3;color:#166534}
        .qp-badge.qp-sent{background:#fffbeb;color:#92400e}
        .qp-badge.qp-declined,.qp-badge.qp-rejected,.qp-badge.qp-expired{background:#fef2f2;color:#991b1b}
        .qp-side{display:grid;justify-items:end;gap:.3rem}
        .qp-amount{font-weight:700;white-space:nowrap}
        .qp-btn{display:inline-block;padding:.45rem 1rem;border-radius:.55rem;background:var(--q-primary,#0f3d3e);color:#fff;text-decoration:none;font-weight:600;font-size:.9rem;white-space:nowrap}
        .qp-btn.qp-quiet{background:transparent;color:var(--q-primary,#0f3d3e);border:1px solid currentColor}
        .qp a:focus-visible{outline:2px solid var(--q-primary,#0f3d3e);outline-offset:2px}
        @media (max-width:520px){.qp-item{grid-template-columns:1fr}.qp-side{justify-items:start;grid-auto-flow:column;justify-content:space-between;align-items:center}}
    </style>
    <div class="qp-top">
        <p class="qp-hello">{{ $t('hello', ['name' => $member->name]) }}</p>
        <a class="qp-btn qp-quiet" href="{{ $account }}">{{ $t('my_account') }}</a>
    </div>
    @if ($intro)<p style="margin:0">{{ $intro }}</p>@endif
    @if (! $ready)
        <p class="qp-note" role="status">{{ $t('verify_first') }}</p>
    @else
        @if (count($sections) > 1)
            <nav class="qp-tabs" aria-label="{{ $t('sections') }}">
                @foreach ($sections as $key => $rows)
                    <a href="#qp-{{ $key }}">{{ $t('section_'.$key) }}<span>{{ count($rows) }}</span></a>
                @endforeach
            </nav>
        @endif
        @foreach ($sections as $key => $rows)
            <section class="qp-section" id="qp-{{ $key }}" aria-labelledby="qp-{{ $key }}-title">
                <h2 id="qp-{{ $key }}-title">{{ $t('section_'.$key) }}</h2>
                @if ($rows === [])
                    <p class="qp-empty">{{ $t('empty_'.$key) }}</p>
                @else
                    <ul class="qp-list">
                        @foreach ($rows as $row)
                            <li class="qp-item">
                                <div>
                                    <strong>{{ $row['title'] ?: ($row['number'] ?? '') }}</strong>
                                    <div class="qp-sub">
                                        @if (! empty($row['number']))<span dir="ltr">{{ $row['number'] }}</span>@endif
                                        @if (! empty($row['name']))<span dir="ltr">{{ $row['name'] }}</span>@endif
                                        @if (! empty($row['size']))<span>{{ $row['size'] }}</span>@endif
                                        <span>{{ $row['date'] }}</span>
                                        @if (! empty($row['status']))<span class="qp-badge qp-{{ $row['status_key'] ?? '' }}">{{ $row['status'] }}</span>@endif
                                    </div>
                                    @if (! empty($row['note']))<div class="qp-sub" style="margin-top:.2rem">{{ $row['note'] }}</div>@endif
                                </div>
                                <div class="qp-side">
                                    @if (! empty($row['total']))<span class="qp-amount">{{ $row['total'] }}</span>@endif
                                    <a class="qp-btn{{ empty($row['action']) ? ' qp-quiet' : '' }}" href="{{ $row['url'] }}" rel="nofollow">{{ $row['action'] ?? ($key === 'contracts' ? $t('view') : $t('download')) }}</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    @endif
</div>
