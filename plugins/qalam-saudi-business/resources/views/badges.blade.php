<div class="qsb-badges">
    @foreach ($badges as $badge)
        @php($tag = $badge['url'] ? 'a' : 'span')
        <{{ $tag }} class="qsb-badge qsb-badge--{{ $badge['key'] }}" @if ($badge['url']) href="{{ $badge['url'] }}" target="_blank" rel="noopener" @endif>
            <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                @if ($badge['key'] === 'vat')
                    <path d="M7 3h10v18l-2.5-1.5L12 21l-2.5-1.5L7 21z"/><path d="M10 8h4M10 12h4M10 16h2"/>
                @elseif ($badge['key'] === 'sbc')
                    <path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/>
                @else
                    <rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>
                @endif
            </svg>
            <span><strong>{{ $badge['title'] }}</strong><small dir="ltr">{{ $badge['detail'] }}</small></span>
        </{{ $tag }}>
    @endforeach
</div>
