<div class="qsb-footer">
    @include('qalam-saudi-business::styles')
    @if ($items !== [])
        <dl>
            @foreach ($items as $item)
                <div><dt>{{ $item['label'] }}:</dt><dd>@if (! empty($item['url']))<a href="{{ $item['url'] }}" @if (str_starts_with($item['url'], 'https://')) target="_blank" rel="noopener" @endif>@endif<bdi{!! $item['ltr'] ? ' dir="ltr"' : '' !!}>{{ $item['value'] }}</bdi>@if (! empty($item['url']))</a>@endif</dd></div>
            @endforeach
        </dl>
    @endif
    @if ($badges !== [])
        @include('qalam-saudi-business::badges', ['badges' => $badges])
    @endif
</div>
