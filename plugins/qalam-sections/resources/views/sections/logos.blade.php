@php use QalamSections\Section; @endphp
<section {!! Section::wrapper($c, 'logos', ! empty($c['grayscale']) ? 'qs-gray' : '') !!}>
    @if (filled($c['heading'] ?? null))<div class="qs-head"><h2>{{ $c['heading'] }}</h2></div>@endif
    <ul>
        @foreach (Section::images($c['logos'] ?? []) as $logo)
            <li><img src="{{ $logo }}" alt="" loading="lazy" decoding="async"></li>
        @endforeach
    </ul>
</section>
