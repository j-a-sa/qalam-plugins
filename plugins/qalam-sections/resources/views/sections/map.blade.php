@php
    use QalamSections\Blocks\MapBlock;
    use QalamSections\Section;
    $urls = MapBlock::urls($c);
    $height = in_array($c['height'] ?? 'md', MapBlock::HEIGHTS, true) ? ($c['height'] ?? 'md') : 'md';
    $address = trim((string) ($c['address'] ?? ''));
@endphp
@if ($urls)
<section {!! Section::wrapper($c, 'map') !!}>
    @if (filled($c['heading'] ?? null))<div class="qs-head"><h2>{{ $c['heading'] }}</h2></div>@endif
    <figure class="qs-map-figure">
        <div class="qs-map-frame qs-map-{{ $height }}"><iframe src="{{ $urls['embed'] }}" title="{{ $address !== '' ? $address : __('qalam-sections::messages.map_title') }}" loading="lazy" referrerpolicy="no-referrer"></iframe></div>
        <figcaption>
            @if ($address !== '')<span class="qs-map-address">{{ $address }}</span>@endif
            <a href="{{ $urls['link'] }}" target="_blank" rel="noopener noreferrer">{{ __('qalam-sections::messages.map_larger') }}</a>
        </figcaption>
    </figure>
</section>
@endif
