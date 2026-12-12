@php
    use QalamSections\Section;
    $plans = array_slice((array) ($c['plans'] ?? []), 0, 4);
    $cols = max(2, count($plans));
@endphp
<section {!! Section::wrapper($c, 'pricing') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <div class="qs-grid qs-cols-{{ $cols }}">
        @foreach ($plans as $plan)
            @php $url = Section::url($plan['button_url'] ?? null); @endphp
            <div class="qs-plan {{ ! empty($plan['featured']) ? 'qs-plan-featured' : '' }}">
                @if (! empty($plan['featured']))<span class="qs-plan-badge">{{ __('qalam-sections::messages.most_popular') }}</span>@endif
                <h3>{{ $plan['name'] ?? '' }}</h3>
                <div class="qs-price">{{ $plan['price'] ?? '' }}@if (filled($plan['period'] ?? null)) <small>/ {{ $plan['period'] }}</small>@endif</div>
                <ul>@foreach (Section::lines($plan['features'] ?? '') as $line)<li>{{ $line }}</li>@endforeach</ul>
                @if ($url && filled($plan['button_label'] ?? null))<a class="qs-btn {{ empty($plan['featured']) ? 'qs-btn-ghost' : '' }}" href="{{ $url }}">{{ $plan['button_label'] }}</a>@endif
            </div>
        @endforeach
    </div>
</section>
