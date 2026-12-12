@php
    use QalamSections\Section;
    $cols = (int) ($c['columns'] ?? 3);
    $cols = in_array($cols, [2, 3, 4], true) ? $cols : 3;
    $numbered = ! empty($c['numbered']);
    $button = trim((string) ($c['button_label'] ?? ''));
    $items = (array) ($c['_items'] ?? []);
    $media = collect($items)->contains(fn ($item) => filled($item['image'] ?? null));
    $list = $numbered ? 'ol' : 'ul';
@endphp
<section {!! Section::wrapper($c, 'image-cards') !!}>
    @if (filled($c['eyebrow'] ?? null) || filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['eyebrow'] ?? null))<span class="qs-eyebrow">{{ $c['eyebrow'] }}</span>@endif
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    @if ($items === [] && filled($c['_hint'] ?? null))
        <p class="qs-icards-hint">{{ $c['_hint'] }}</p>
    @endif
    @if ($items !== [])
        <{{ $list }} class="qs-icards qs-icards-{{ $cols }}{{ $numbered ? ' qs-icards-numbered' : '' }}" role="list">
            @foreach ($items as $i => $item)
                @php
                    $href = $item['url'] ?? null;
                    $stretch = $href && $button === '';
                    $number = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
                @endphp
                <li>
                    <article class="qs-icard{{ $stretch ? ' qs-icard-linked' : '' }}">
                        @if ($media)
                            <div class="qs-icard-media">
                                @if (filled($item['image'] ?? null))
                                    <img src="{{ $item['image'] }}" alt="{{ $item['title'] }}" loading="lazy" decoding="async"@if (! empty($item['width']) && ! empty($item['height'])) width="{{ (int) $item['width'] }}" height="{{ (int) $item['height'] }}"@endif>
                                @endif
                                @if ($numbered)<span class="qs-icard-num" aria-hidden="true">{{ $number }}</span>@endif
                            </div>
                        @endif
                        <div class="qs-icard-body">
                            @if ($numbered && ! $media)<span class="qs-icard-num" aria-hidden="true">{{ $number }}</span>@endif
                            <h3 class="qs-icard-title">
                                @if ($stretch)<a class="qs-icard-link" href="{{ $href }}">{{ $item['title'] }}</a>@else{{ $item['title'] }}@endif
                            </h3>
                            @if (filled($item['text'] ?? null))<p>{!! Section::text($item['text']) !!}</p>@endif
                            @if ($href && $button !== '')
                                <a class="qs-btn qs-icard-btn" href="{{ $href }}">{{ $button }}<span class="qs-sr"> — {{ $item['title'] }}</span></a>
                            @endif
                        </div>
                    </article>
                </li>
            @endforeach
        </{{ $list }}>
    @endif
</section>
