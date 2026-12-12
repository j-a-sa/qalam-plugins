@php
    use QalamSections\Blocks\IconListBlock;
    use QalamSections\Section;
    $items = IconListBlock::items($c);
    $cols = (int) ($c['columns'] ?? 1);
    $cols = in_array($cols, [1, 2, 3], true) ? $cols : 1;
@endphp
@if ($items !== [])
<section {!! Section::wrapper($c, 'icon-list') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <ul class="qs-ilist qs-ilist-{{ $cols }}" role="list">
        @foreach ($items as $item)
            <li>
                <span class="qs-ilist-icon">{!! $item['icon'] !!}</span>
                <div>
                    <h3>@if ($item['url'])<a href="{{ $item['url'] }}">{{ $item['title'] }}</a>@else{{ $item['title'] }}@endif</h3>
                    @if ($item['text'] !== '')<p>{!! Section::text($item['text']) !!}</p>@endif
                </div>
            </li>
        @endforeach
    </ul>
</section>
@endif
