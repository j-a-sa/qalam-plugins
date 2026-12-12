<div class="qalam-plans" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;margin:1.5rem 0">
    @foreach ($plans as $plan)
        <div style="display:flex;flex-direction:column;gap:.4rem;padding:1.3rem;border:1px solid {{ $plan['featured'] ? 'var(--q-primary,#0f3d3e)' : 'rgba(0,0,0,.12)' }};border-radius:1rem">
            <strong style="font-size:1.15rem">{{ $plan['name'] }}</strong>
            <span style="font-size:1.4rem;font-weight:800">{{ $plan['price'] }}</span>
            <span style="opacity:.7">{{ $plan['period'] }}</span>
            @if ($plan['summary'])<p style="margin:.3rem 0">{{ $plan['summary'] }}</p>@endif
            @if ($plan['features'])<ul style="margin:0;padding-inline-start:1.1rem">@foreach ($plan['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
            <a href="{{ $join }}?plan={{ rawurlencode($plan['slug']) }}" style="margin-top:auto;display:inline-flex;justify-content:center;padding:.65rem 1.2rem;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;text-decoration:none;font-weight:700">{{ __('qalam-memberships::messages.choose') }}</a>
        </div>
    @endforeach
</div>
