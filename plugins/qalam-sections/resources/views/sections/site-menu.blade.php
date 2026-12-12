@php
    use QalamSections\Section;
    $items = (array) ($c['_items'] ?? []);
    $brand = $c['_brand'] ?? null;
    $menu = $c['_menu'] ?? 'qs-menu';
    $attributes = fn (array $item) => ($item['target'] ? ' target="_blank" rel="noopener"' : '').($item['active'] ? ' aria-current="page"' : '');
@endphp
<nav {!! Section::wrapper($c, 'site-menu', 'qs-menu-'.($c['_align'] ?? 'end')) !!} aria-label="{{ $c['_label'] ?? '' }}" data-qs-menu>
    <div class="qs-menu-bar">
        @if ($brand)
            <a class="qs-menu-brand" href="{{ $brand['url'] }}">@if ($brand['logo'])<img src="{{ $brand['logo'] }}" alt="{{ $brand['title'] }}">@else<span>{{ $brand['title'] }}</span>@endif</a>
        @endif
        @if ($items !== [])
            <button type="button" class="qs-menu-toggle" aria-expanded="false" aria-controls="{{ $menu }}" hidden><span class="qs-menu-bars" aria-hidden="true"></span><span class="qs-sr">{{ $c['_label'] ?? '' }}</span></button>
            <ul class="qs-menu-list" id="{{ $menu }}">
                @foreach ($items as $item)
                    <li{!! $item['children'] ? ' class="qs-menu-parent"' : '' !!}>
                        <a href="{{ $item['url'] }}"{!! $attributes($item) !!}>{{ $item['label'] }}</a>
                        @if ($item['children'])
                            <ul class="qs-menu-sub">
                                @foreach ($item['children'] as $child)
                                    <li><a href="{{ $child['url'] }}"{!! $attributes($child) !!}>{{ $child['label'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</nav>
