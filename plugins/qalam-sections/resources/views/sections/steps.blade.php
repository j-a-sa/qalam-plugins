@php use QalamSections\Section; @endphp
<section {!! Section::wrapper($c, 'steps') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <ol>
        @foreach ((array) ($c['items'] ?? []) as $item)
            <li><h3>{{ $item['title'] ?? '' }}</h3>@if (filled($item['text'] ?? null))<p>{!! Section::text($item['text']) !!}</p>@endif</li>
        @endforeach
    </ol>
</section>
