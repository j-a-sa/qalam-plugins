@include('qalam-branches::styles')
<div class="qbr">
    <h1 class="q-article__title">{{ $title }}</h1>
    @if ($intro)<p>{{ $intro }}</p>@endif
    @if (count($cities) > 1)
        <form class="qbr-filter" method="get" action="{{ $action }}" role="search">
            <label for="qbr-city">{{ __('qalam-branches::messages.city') }}</label>
            <select id="qbr-city" name="city" data-qbr-city>
                <option value="">{{ __('qalam-branches::messages.all_cities') }}</option>
                @foreach ($cities as $option)<option value="{{ $option }}" @selected($option === $city)>{{ $option }}</option>@endforeach
            </select>
            <button type="submit">{{ __('qalam-branches::messages.show') }}</button>
        </form>
        <script nonce="{{ \App\Core\Security\Csp::nonce() }}">document.querySelector('[data-qbr-city]').addEventListener('change', function () { this.form.submit(); });</script>
    @endif
    @if ($branches === [])
        <p class="qbr-empty">{{ __('qalam-branches::messages.empty') }}</p>
    @else
        <p class="qbr-place" aria-live="polite">{{ trans_choice('qalam-branches::messages.count', count($branches), ['count' => count($branches)]) }}</p>
        @include('qalam-branches::cards', ['branches' => $branches, 'embedded' => false])
    @endif
    @if ($schema)<script type="application/ld+json" nonce="{{ \App\Core\Security\Csp::nonce() }}">{!! $schema !!}</script>@endif
</div>
