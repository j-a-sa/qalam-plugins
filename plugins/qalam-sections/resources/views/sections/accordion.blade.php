@php
    use QalamSections\Blocks\AccordionBlock;
    use QalamSections\Section;
    $items = AccordionBlock::items($c);
    $single = ! empty($c['single']);
    $first = AccordionBlock::firstOpen($c);
    $group = $items !== [] && $single ? Section::domId('qs-acc', [$c['items'] ?? [], $c['heading'] ?? null, $c['anchor'] ?? null]) : '';
@endphp
@if ($items !== [])
<section {!! Section::wrapper($c, 'accordion') !!}@if ($single) data-qs-acc @endif>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <div class="qs-acc">
        @foreach ($items as $i => $item)
            <details class="qs-acc-item"@if ($single) name="{{ $group }}"@endif @if ($i === 0 && $first) open @endif>
                <summary>{{ $item['title'] }}</summary>
                <div class="qs-acc-body">{!! $item['body'] !!}</div>
            </details>
        @endforeach
    </div>
</section>
@endif
