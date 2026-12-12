@php
    use QalamSections\Blocks\TimelineBlock;
    use QalamSections\Section;
    $items = TimelineBlock::items($c);
@endphp
@if ($items !== [])
<section {!! Section::wrapper($c, 'timeline') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <ol class="qs-tl" role="list">
        @foreach ($items as $item)
            <li>
                <div class="qs-tl-card">
                    @if ($item['date'] !== '')<span class="qs-tl-date">{{ $item['date'] }}</span>@endif
                    <h3>{{ $item['title'] }}</h3>
                    @if ($item['text'] !== '')<p>{!! Section::text($item['text']) !!}</p>@endif
                </div>
            </li>
        @endforeach
    </ol>
</section>
@endif
