@php
    use QalamSections\Section;
    $cols = (int) ($c['columns'] ?? 3);
    $cols = in_array($cols, [2, 3, 4], true) ? $cols : 3;
@endphp
<section {!! Section::wrapper($c, 'features') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <div class="qs-grid qs-cols-{{ $cols }}">
        @foreach ((array) ($c['items'] ?? []) as $item)
            @php $href = Section::cardUrl($item['url'] ?? null); @endphp
            <div class="qs-card{{ $href ? ' qs-card-linked' : '' }}">
                @if (filled($item['icon'] ?? null))<span class="qs-icon" aria-hidden="true">{{ $item['icon'] }}</span>@endif
                @if ($href)
                    <h3><a class="qs-card-link" href="{{ $href }}">{{ $item['title'] ?? '' }}</a></h3>
                @else
                    <h3>{{ $item['title'] ?? '' }}</h3>
                @endif
                @if (filled($item['text'] ?? null))<p>{!! Section::text($item['text']) !!}</p>@endif
            </div>
        @endforeach
    </div>
</section>
