<div class="qsb-card">
    @include('qalam-saudi-business::styles')
    @if ($items !== [])
        <dl>
            @foreach ($items as $item)
                <dt>{{ $item['label'] }}</dt>
                <dd>@if (! empty($item['url']))<a href="{{ $item['url'] }}" @if (str_starts_with($item['url'], 'https://')) target="_blank" rel="noopener" @endif>@endif<bdi{!! $item['ltr'] ? ' dir="ltr"' : '' !!}>{{ $item['value'] }}</bdi>@if (! empty($item['url']))</a>@endif</dd>
            @endforeach
        </dl>
    @endif
    @if ($map && ! isset($items['address']['url']))
        <p><a href="{{ $map }}" target="_blank" rel="noopener">{{ __('qalam-saudi-business::messages.open_map') }}</a></p>
    @endif
    @if ($badges !== [])
        @include('qalam-saudi-business::badges', ['badges' => $badges])
    @endif
</div>
