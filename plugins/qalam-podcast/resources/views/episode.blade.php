@include('qalam-podcast::styles')
<article class="qpod">
    <a class="qpod-back" href="{{ $back }}">{{ __('qalam-podcast::messages.all_episodes', ['show' => $show['title']]) }}</a>
    <h1 class="q-article__title">{{ $episode['title'] }}</h1>
    @include('qalam-podcast::player', ['episode' => $episode, 'embedded' => false])
    @if ($episode['summary'])<p><strong>{{ $episode['summary'] }}</strong></p>@endif
    @if ($episode['notes'])<div class="qpod-notes q-content">{!! $episode['notes'] !!}</div>@endif
    <p><a class="qpod-feed" href="{{ $feed }}">{{ __('qalam-podcast::messages.subscribe_feed') }}</a></p>
    <script type="application/ld+json" nonce="{{ \App\Core\Security\Csp::nonce() }}">{!! $schema !!}</script>
</article>
