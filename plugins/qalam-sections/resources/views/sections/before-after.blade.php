@php
    use QalamSections\Blocks\BeforeAfterBlock;
    use QalamSections\Section;
    $images = BeforeAfterBlock::images($c);
    $start = BeforeAfterBlock::start($c);
    $before = BeforeAfterBlock::label($c, 'before');
    $after = BeforeAfterBlock::label($c, 'after');
@endphp
@if ($images !== null)
<section {!! Section::wrapper($c, 'before-after') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <div class="qs-ba-box" dir="ltr" data-qs-ba>
        <figure class="qs-ba-pane qs-ba-before"><img src="{{ $images['before'] }}" alt="{{ $before !== '' ? $before : Section::label('ba_before') }}" loading="lazy" decoding="async">@if ($before !== '')<figcaption class="qs-ba-tag" dir="auto">{{ $before }}</figcaption>@endif</figure>
        <figure class="qs-ba-pane qs-ba-after"><img src="{{ $images['after'] }}" alt="{{ $after !== '' ? $after : Section::label('ba_after') }}" loading="lazy" decoding="async">@if ($after !== '')<figcaption class="qs-ba-tag" dir="auto">{{ $after }}</figcaption>@endif</figure>
        <input class="qs-ba-range" type="range" min="0" max="100" step="1" value="{{ $start }}" aria-label="{{ Section::label('ba_slider') }}" hidden>
    </div>
</section>
@endif
