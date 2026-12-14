@include('qalam-podcast::styles')
<div class="qpod qpod-player">
    <div class="qpod-player__top">
        @if ($episode['image'])<img src="{{ $episode['image'] }}" alt="" loading="lazy" width="64" height="64">@endif
        <div>
            @if (! empty($embedded))<p class="qpod-player__title"><a href="{{ $episode['url'] }}">{{ $episode['title'] }}</a></p>@endif
            <div class="qpod-meta">
                @if ($episode['label'])<span>{{ $episode['label'] }}</span>@endif
                @if ($episode['date'])<time datetime="{{ $episode['iso'] }}">{{ $episode['date'] }}</time>@endif
                @if ($episode['duration'])<span>{{ __('qalam-podcast::messages.duration') }}: <bdi dir="ltr">{{ $episode['duration'] }}</bdi></span>@endif
            </div>
        </div>
    </div>
    @if ($episode['audio'])
        <audio controls preload="none" src="{{ $episode['audio'] }}" aria-label="{{ __('qalam-podcast::messages.listen', ['title' => $episode['title']]) }}"></audio>
        <a href="{{ $episode['audio'] }}" download class="qpod-meta">{{ __('qalam-podcast::messages.download') }}</a>
    @endif
</div>
