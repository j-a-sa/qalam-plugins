<ol class="qc-outline">
    @foreach ($lessons as $item)
        @php($open = $item['preview'] || $enrolled)
        <li class="{{ ($currentId ?? null) === $item['id'] ? 'qc-current' : '' }}">
            <span class="qc-mark" aria-hidden="true">{{ $item['done'] ? '✓' : ($open ? '▶' : '🔒') }}</span>
            @if ($open)<a href="{{ $item['url'] }}" @if (($currentId ?? null) === $item['id']) aria-current="page" @endif>{{ $item['title'] }}</a>@else<span>{{ $item['title'] }}</span>@endif
            @if ($item['done'])<span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)">{{ __('qalam-courses::messages.done') }}</span>@endif
            <span class="qc-min">@if ($item['preview'] && ! $enrolled){{ __('qalam-courses::messages.preview') }} · @endif{{ $item['minutes'] ? __('qalam-courses::messages.minutes', ['count' => $item['minutes']]) : '' }}</span>
        </li>
    @endforeach
</ol>
