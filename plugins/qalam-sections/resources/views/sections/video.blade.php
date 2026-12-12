@php
    use QalamSections\Section;
    $embed = Section::video($c['url'] ?? null);
@endphp
@if ($embed)
<section {!! Section::wrapper($c, 'video') !!}>
    @if (filled($c['heading'] ?? null))<div class="qs-head"><h2>{{ $c['heading'] }}</h2></div>@endif
    <figure style="margin:0">
        <div class="qs-video-frame"><iframe src="{{ $embed }}" title="{{ $c['heading'] ?? 'video' }}" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
        @if (filled($c['text'] ?? null))<figcaption>{!! Section::text($c['text']) !!}</figcaption>@endif
    </figure>
</section>
@endif
