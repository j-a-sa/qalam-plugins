@php
    use QalamSections\Section;
    $primary = Section::url($c['primary_url'] ?? null);
    $secondary = Section::url($c['secondary_url'] ?? null);
@endphp
<section {!! Section::wrapper($c, 'cta') !!}>
    <h2>{{ $c['heading'] ?? '' }}</h2>
    @if (filled($c['text'] ?? null))<p>{!! Section::text($c['text']) !!}</p>@endif
    <div class="qs-actions">
        @if ($primary && filled($c['primary_label'] ?? null))<a class="qs-btn" href="{{ $primary }}">{{ $c['primary_label'] }}</a>@endif
        @if ($secondary && filled($c['secondary_label'] ?? null))<a class="qs-btn qs-btn-ghost" href="{{ $secondary }}">{{ $c['secondary_label'] }}</a>@endif
    </div>
</section>
