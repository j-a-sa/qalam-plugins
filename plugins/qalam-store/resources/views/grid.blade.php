<div class="qs-grid-embed">
    @include('qalam-store::styles')
    <div class="qs-grid">
        @foreach ($products as $product)
            @include('qalam-store::card', ['product' => $product])
        @endforeach
    </div>
    <p style="margin-top:1rem"><a href="{{ $all }}">{{ __('qalam-store::messages.view_all') }}</a></p>
</div>
