@php
    use QalamSections\Section;
    $items = array_slice((array) ($c['items'] ?? []), 0, 6);
    $cols = min(4, max(2, count($items)));
@endphp
<section {!! Section::wrapper($c, 'stats') !!}>
    @if (filled($c['heading'] ?? null))<div class="qs-head"><h2>{{ $c['heading'] }}</h2></div>@endif
    <div class="qs-grid qs-cols-{{ $cols }}">
        @foreach ($items as $item)
            <div class="qs-stat"><b>{{ $item['value'] ?? '' }}</b><span>{{ $item['label'] ?? '' }}</span></div>
        @endforeach
    </div>
</section>
