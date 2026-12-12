<a class="qs-card" href="{{ $product['url'] }}">
    <span class="qs-card__media">@if ($product['cover'])<img src="{{ $product['cover'] }}" alt="{{ $product['name'] }}" loading="lazy">@endif</span>
    <span class="qs-card__body">
        <strong>{{ $product['name'] }}</strong>
        <span class="qs-price">@if (! empty($product['from'])){{ __('qalam-store::messages.from') }} @endif{{ $product['price'] }}@if (! empty($product['per'])) {{ $product['per'] }}@endif @if ($product['compare_price'])<s>{{ $product['compare_price'] }}</s>@endif</span>
        @unless ($product['in_stock'])<span class="qs-badge">{{ __('qalam-store::messages.out_of_stock_short') }}</span>@endunless
    </span>
</a>
