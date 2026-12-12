@php
    use QalamSections\Section;
    $layout = $c['layout'] ?? 'center';
    $layout = in_array($layout, ['center', 'split', 'cover'], true) ? $layout : 'center';
    $image = Section::image($c['image'] ?? null);
    $layout = $layout === 'cover' && ! $image ? 'center' : $layout;
    $primary = Section::url($c['primary_url'] ?? null);
    $secondary = Section::url($c['secondary_url'] ?? null);
@endphp
<section {!! Section::wrapper($c, 'hero', 'qs-hero-'.$layout, $layout === 'cover' ? $image : null) !!}>
    <div>
        @if (filled($c['eyebrow'] ?? null))<span class="qs-eyebrow">{{ $c['eyebrow'] }}</span>@endif
        <h1>{{ $c['heading'] ?? '' }}</h1>
        @if (filled($c['text'] ?? null))<p class="qs-lead">{!! Section::text($c['text']) !!}</p>@endif
        @if (($primary && filled($c['primary_label'] ?? null)) || ($secondary && filled($c['secondary_label'] ?? null)))
            <div class="qs-actions">
                @if ($primary && filled($c['primary_label'] ?? null))<a class="qs-btn" href="{{ $primary }}">{{ $c['primary_label'] }}</a>@endif
                @if ($secondary && filled($c['secondary_label'] ?? null))<a class="qs-btn qs-btn-ghost" href="{{ $secondary }}">{{ $c['secondary_label'] }}</a>@endif
            </div>
        @endif
    </div>
    @if ($image && $layout !== 'cover')
        <div class="qs-hero-media"><img src="{{ $image }}" alt="" loading="eager" decoding="async"></div>
    @endif
</section>
