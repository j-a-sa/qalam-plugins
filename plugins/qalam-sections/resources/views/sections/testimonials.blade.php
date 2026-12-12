@php
    use QalamSections\Blocks\TestimonialsBlock;
    use QalamSections\Icons;
    use QalamSections\Section;
    $items = TestimonialsBlock::items($c);
    $slider = ($c['layout'] ?? 'grid') === 'slider';
    $cols = (int) ($c['columns'] ?? 3);
    $cols = in_array($cols, [2, 3], true) ? $cols : 3;
    $star = Icons::svg('star');
@endphp
@if ($items !== [])
<section {!! Section::wrapper($c, 'testimonials', $slider ? 'qs-tst-slider' : '') !!}@if ($slider) data-qs-slider @endif>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    @if ($slider && count($items) > 1)
        <div class="qs-tst-nav" hidden>
            <button type="button" data-qs-prev aria-label="{{ Section::label('slider_previous') }}"><span aria-hidden="true">&#8249;</span></button>
            <button type="button" data-qs-next aria-label="{{ Section::label('slider_next') }}"><span aria-hidden="true">&#8250;</span></button>
        </div>
    @endif
    <ul class="qs-tst qs-tst-{{ $cols }}" role="list"@if ($slider) tabindex="0" aria-label="{{ filled($c['heading'] ?? null) ? $c['heading'] : Section::label('testimonials') }}"@endif>
        @foreach ($items as $item)
            <li>
                <figure class="qs-tst-card">
                    @if ($item['stars'] > 0)
                        <div class="qs-stars" role="img" aria-label="{{ Section::label('stars_label', $item['stars']) }}">@for ($s = 1; $s <= 5; $s++)<span class="qs-star{{ $s <= $item['stars'] ? ' qs-star-on' : '' }}">{!! $star !!}</span>@endfor</div>
                    @endif
                    <blockquote><p>{!! Section::text($item['quote']) !!}</p></blockquote>
                    <figcaption>
                        <span class="qs-avatar" aria-hidden="true">@if ($item['photo'])<img src="{{ $item['photo'] }}" alt="" loading="lazy" decoding="async">@else{{ $item['initials'] }}@endif</span>
                        <span class="qs-tst-who"><b>{{ $item['name'] }}</b>@if ($item['role'] !== '')<span>{{ $item['role'] }}</span>@endif</span>
                    </figcaption>
                </figure>
            </li>
        @endforeach
    </ul>
</section>
@endif
