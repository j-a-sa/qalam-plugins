@include('qalam-podcast::styles')
<div class="qpod">
    <header class="qpod-head">
        @if ($show['cover'])<img src="{{ $show['cover'] }}" alt="" width="132" height="132">@endif
        <div>
            <h1 class="q-article__title">{{ $show['title'] }}</h1>
            <p>{{ $show['description'] }}</p>
            <a class="qpod-feed" href="{{ $feed }}"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="6" cy="18" r="2.5"/><path d="M4 10a10 10 0 0 1 10 10h-3a7 7 0 0 0-7-7zM4 4a16 16 0 0 1 16 16h-3A13 13 0 0 0 4 7z"/></svg>{{ __('qalam-podcast::messages.subscribe_feed') }}</a>
        </div>
    </header>
    @if ($episodes === [])
        <p class="qpod-empty">{{ __('qalam-podcast::messages.empty') }}</p>
    @else
        <ul class="qpod-list">
            @foreach ($episodes as $episode)
                <li class="qpod-card">
                    <h2><a href="{{ $episode['url'] }}">{{ $episode['title'] }}</a></h2>
                    <div class="qpod-meta">
                        @if ($episode['label'])<span>{{ $episode['label'] }}</span>@endif
                        @if ($episode['date'])<time datetime="{{ $episode['iso'] }}">{{ $episode['date'] }}</time>@endif
                        @if ($episode['duration'])<span><bdi dir="ltr">{{ $episode['duration'] }}</bdi></span>@endif
                    </div>
                    @if ($episode['summary'])<p>{{ $episode['summary'] }}</p>@endif
                    @if ($episode['audio'])<audio controls preload="none" src="{{ $episode['audio'] }}" style="width:100%" aria-label="{{ __('qalam-podcast::messages.listen', ['title' => $episode['title']]) }}"></audio>@endif
                </li>
            @endforeach
        </ul>
        {!! $links !!}
    @endif
</div>
