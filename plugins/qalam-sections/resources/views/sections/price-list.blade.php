@php
    use QalamSections\Blocks\PriceListBlock;
    use QalamSections\Section;
    $groups = PriceListBlock::groups($c);
    $cols = (int) ($c['columns'] ?? 2) === 1 ? 1 : 2;
@endphp
@if ($groups !== [])
<section {!! Section::wrapper($c, 'price-list') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <div class="qs-pl qs-pl-{{ $cols }}">
        @foreach ($groups as $group)
            <div class="qs-pl-group">
                @if ($group['title'] !== '')<h3>{{ $group['title'] }}</h3>@endif
                <ul class="qs-pl-items" role="list">
                    @foreach ($group['items'] as $item)
                        <li>
                            <div class="qs-pl-row"><span class="qs-pl-name">{{ $item['name'] }}</span><span class="qs-pl-dots" aria-hidden="true"></span>@if ($item['price'] !== '')<span class="qs-pl-price">{{ $item['price'] }}</span>@endif</div>
                            @if ($item['description'] !== '')<p class="qs-pl-desc">{!! Section::text($item['description']) !!}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</section>
@endif
