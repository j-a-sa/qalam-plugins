<div class="qj-list">
    <style>
        .qj-list{display:grid;gap:.8rem;margin:1.25rem 0}
        .qj-filters{display:flex;gap:.6rem;flex-wrap:wrap;align-items:end;margin-bottom:.4rem}
        .qj-filters label{display:grid;gap:.25rem;font-size:.85rem;font-weight:600}
        .qj-filters select{padding:.5rem .7rem;border:1px solid var(--q-border,rgba(0,0,0,.18));border-radius:.55rem;font:inherit;background:var(--q-background,#fff);color:var(--q-text,inherit)}
        .qj-filters button,.qj-apply{padding:.55rem 1.1rem;border:0;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:700;text-decoration:none;cursor:pointer;white-space:nowrap}
        .qj-item{display:flex;gap:1rem;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:1rem 1.1rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.8rem;background:var(--q-surface,transparent)}
        .qj-item h3{margin:0 0 .25rem;font-size:1.08rem}
        .qj-item h3 a{color:inherit;text-decoration:none}
        .qj-meta{display:flex;gap:.4rem;flex-wrap:wrap;font-size:.82rem}
        .qj-tag{padding:.15rem .55rem;border-radius:1rem;background:rgba(127,127,127,.14)}
        .qj-summary{margin:.4rem 0 0;font-size:.92rem;opacity:.85}
        .qj-empty{padding:1.2rem;border-radius:.8rem;background:rgba(127,127,127,.1)}
        .qj-all{font-weight:700}
    </style>
    @if (empty($embedded) && (count($departments ?? []) > 0 || count($types ?? []) > 0))
        <form class="qj-filters" method="get" action="{{ $action }}">
            @if (count($departments) > 0)
                <label>{{ __('qalam-jobs::messages.department') }}
                    <select name="department"><option value="">{{ __('qalam-jobs::messages.all_departments') }}</option>@foreach ($departments as $d)<option value="{{ $d }}" @selected($d === $department)>{{ $d }}</option>@endforeach</select>
                </label>
            @endif
            <label>{{ __('qalam-jobs::messages.type') }}
                <select name="type"><option value="">{{ __('qalam-jobs::messages.all_types') }}</option>@foreach ($types as $value => $label)<option value="{{ $value }}" @selected($value === $type)>{{ $label }}</option>@endforeach</select>
            </label>
            <button type="submit">{{ __('qalam-jobs::messages.filter') }}</button>
        </form>
    @endif
    @forelse ($jobs as $job)
        <article class="qj-item">
            <div>
                <h3><a href="{{ $job['url'] }}">{{ $job['title'] }}</a></h3>
                <div class="qj-meta">
                    @foreach (array_filter([$job['department'], $job['location'], $job['type'], $job['workplace']]) as $tag)<span class="qj-tag">{{ $tag }}</span>@endforeach
                </div>
                @if ($job['summary'] !== '')<p class="qj-summary">{{ $job['summary'] }}</p>@endif
            </div>
            <a class="qj-apply" href="{{ $job['url'] }}">{{ __('qalam-jobs::messages.view_job') }}</a>
        </article>
    @empty
        <p class="qj-empty">{{ __('qalam-jobs::messages.none') }}</p>
    @endforelse
    @if (! empty($embedded) && count($jobs) > 0)<a class="qj-all" href="{{ $all }}">{{ __('qalam-jobs::messages.all_jobs') }} {{ qalam_dir() === 'rtl' ? '←' : '→' }}</a>@endif
</div>
