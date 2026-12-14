<style>
.qly{--qly-line:color-mix(in srgb,currentColor 14%,transparent);--qly-soft:color-mix(in srgb,currentColor 5%,transparent)}
.qly-hero{display:grid;gap:.3rem;padding:1.4rem;border-radius:16px;background:var(--qly-soft);border:1px solid var(--qly-line);margin:1rem 0 1.5rem}
.qly-hero strong{font-size:2.4rem;line-height:1.1}
.qly-grid{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,18rem),1fr));margin-bottom:1.5rem}
.qly-box{padding:1rem;border:1px solid var(--qly-line);border-radius:14px}
.qly-box h2{margin:0 0 .4rem;font-size:1.05rem}
.qly-copy{display:flex;gap:.5rem;margin-top:.5rem}
.qly-copy input{flex:1;font:inherit;padding:.45rem .6rem;border:1px solid var(--qly-line);border-radius:.5rem;background:transparent;color:inherit}
.qly-copy button{font:inherit;padding:.45rem .9rem;border:1px solid var(--qly-line);border-radius:.5rem;background:var(--qly-soft);color:inherit;cursor:pointer}
.qly-table{width:100%;border-collapse:collapse}
.qly-table th,.qly-table td{text-align:start;padding:.5rem .6rem;border-bottom:1px solid var(--qly-line)}
.qly-plus{color:#166534;font-weight:700}
.qly-minus{color:#991b1b;font-weight:700}
</style>
<div class="qly">
    <h1 class="q-article__title">{{ __('qalam-loyalty::messages.page_title') }}</h1>
    <div class="qly-hero">
        <span>{{ __('qalam-loyalty::messages.hello', ['name' => $name]) }}</span>
        <strong>{{ number_format($points) }} <small style="font-size:1rem">{{ __('qalam-loyalty::messages.points') }}</small></strong>
        <span>{{ __('qalam-loyalty::messages.worth', ['amount' => $worth]) }}</span>
    </div>
    <div class="qly-grid">
        <div class="qly-box"><h2>{{ __('qalam-loyalty::messages.earn_title') }}</h2><p style="margin:0">{{ $earn }}</p></div>
        <div class="qly-box"><h2>{{ __('qalam-loyalty::messages.spend_title') }}</h2><p style="margin:0">{{ $spend }}</p><p style="margin:.4rem 0 0"><a href="{{ $store }}">{{ __('qalam-loyalty::messages.shop') }}</a></p></div>
        <div class="qly-box">
            <h2>{{ __('qalam-loyalty::messages.invite_title') }}</h2>
            <p style="margin:0">{{ $invite_text }}</p>
            <div class="qly-copy"><input type="text" value="{{ $invite }}" readonly dir="ltr" aria-label="{{ __('qalam-loyalty::messages.invite_title') }}" data-qly-link><button type="button" data-qly-copy>{{ __('qalam-loyalty::messages.copy') }}</button></div>
            <script nonce="{{ \App\Core\Security\Csp::nonce() }}">document.querySelector('[data-qly-copy]').addEventListener('click', function () { var i = document.querySelector('[data-qly-link]'); i.select(); if (navigator.clipboard) navigator.clipboard.writeText(i.value); this.textContent = {{ \Illuminate\Support\Js::from(__('qalam-loyalty::messages.copied')) }}; });</script>
        </div>
    </div>
    <h2>{{ __('qalam-loyalty::messages.history') }}</h2>
    @if ($entries === [])
        <p>{{ __('qalam-loyalty::messages.no_history') }}</p>
    @else
        <table class="qly-table">
            <thead><tr><th>{{ __('qalam-loyalty::messages.date') }}</th><th>{{ __('qalam-loyalty::messages.type') }}</th><th>{{ __('qalam-loyalty::messages.points') }}</th><th>{{ __('qalam-loyalty::messages.note') }}</th></tr></thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr><td>{{ $entry['date'] }}</td><td>{{ $entry['type'] }}</td><td class="{{ $entry['positive'] ? 'qly-plus' : 'qly-minus' }}" dir="ltr" style="text-align:end">{{ $entry['points'] }}</td><td>{{ $entry['note'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
