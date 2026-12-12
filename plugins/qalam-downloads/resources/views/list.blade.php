<div class="qd-list">
    <style>
        .qd-list{display:grid;gap:.7rem;margin:1.25rem 0}
        .qd-cat{margin:1.2rem 0 .2rem;font-size:1.1rem}
        .qd-item{display:flex;gap:1rem;align-items:center;padding:.9rem 1rem;border:1px solid rgba(0,0,0,.1);border-radius:.8rem;background:var(--q-surface,#fff)}
        .qd-badge{flex:0 0 3rem;height:3rem;border-radius:.6rem;display:grid;place-items:center;background:rgba(0,0,0,.05);font-size:.72rem;font-weight:800;letter-spacing:.03em}
        .qd-main{flex:1;min-width:0}
        .qd-main strong{display:block}
        .qd-meta{font-size:.82rem;opacity:.7}
        .qd-btn{padding:.55rem 1rem;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;text-decoration:none;font-weight:700;white-space:nowrap}
    </style>
    @php($current = null)
    @foreach ($files as $file)
        @if (($grouped ?? false) && $file['category'] !== $current)
            @php($current = $file['category'])
            @if ($current !== '')<h2 class="qd-cat">{{ $current }}</h2>@endif
        @endif
        <div class="qd-item">
            <span class="qd-badge" aria-hidden="true">{{ $file['type'] }}</span>
            <div class="qd-main">
                <strong>{{ $file['title'] }}</strong>
                @if ($file['description'])<div>{{ $file['description'] }}</div>@endif
                <div class="qd-meta">
                    {{ implode(' · ', array_filter([$file['version'] ? __('qalam-downloads::messages.version', ['version' => $file['version']]) : null, $file['size'], trans_choice('qalam-downloads::messages.count', $file['downloads'], ['count' => number_format($file['downloads'])])])) }}
                    @if ($file['locked']) · 🔒 {{ __('qalam-downloads::messages.access_'.$file['access']) }}@endif
                </div>
            </div>
            <a class="qd-btn" href="{{ $file['url'] }}" rel="nofollow">{{ __('qalam-downloads::messages.download') }}</a>
        </div>
    @endforeach
</div>
