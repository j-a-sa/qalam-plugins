@include('qalam-branches::styles')
<article class="qbr">
    <a class="qbr-back" href="{{ $back }}">{{ __('qalam-branches::messages.all_branches') }}</a>
    <h1 class="q-article__title">{{ $branch['name'] }}</h1>
    <p class="qbr-place">{{ $branch['place'] }}</p>
    @if ($branch['status'])<p><span class="qbr-badge {{ $branch['open'] ? 'qbr-badge--open' : '' }}">{{ $branch['status'] }}</span></p>@endif
    <div class="qbr-detail">
        <div>
            <ul class="qbr-contact">
                @if ($branch['address'])<li><strong>{{ __('qalam-branches::messages.address') }}:</strong> {{ $branch['address'] }}@if ($branch['postal']) ({{ $branch['postal'] }})@endif</li>@endif
                @if ($branch['phone'])<li><strong>{{ __('qalam-branches::messages.phone') }}:</strong> <a href="tel:{{ $branch['phone'] }}"><bdi dir="ltr">{{ $branch['phone'] }}</bdi></a></li>@endif
                @if ($branch['whatsapp'])<li><a href="{{ $branch['whatsapp'] }}" rel="noopener" target="_blank">{{ __('qalam-branches::messages.whatsapp_chat') }}</a></li>@endif
                @if ($branch['email'])<li><strong>{{ __('qalam-branches::messages.email') }}:</strong> <a href="mailto:{{ $branch['email'] }}">{{ $branch['email'] }}</a></li>@endif
                @if ($branch['directions'])<li><a href="{{ $branch['directions'] }}" rel="noopener" target="_blank">{{ __('qalam-branches::messages.directions') }}</a></li>@endif
            </ul>
            @if ($week !== [])
                <h2>{{ __('qalam-branches::messages.hours') }}</h2>
                <table class="qbr-hours">
                    <tbody>
                        @foreach ($week as $row)<tr @class(['is-today' => $row['today']])><th scope="row">{{ $row['day'] }}</th><td>{{ $row['text'] }}</td></tr>@endforeach
                    </tbody>
                </table>
            @endif
            @if ($branch['note'])<p>{{ $branch['note'] }}</p>@endif
        </div>
        <div>
            @if ($map)
                <iframe class="qbr-map" src="{{ $map }}" title="{{ __('qalam-branches::messages.map_of', ['name' => $branch['name']]) }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            @elseif ($branch['image'])
                <img src="{{ $branch['image'] }}" alt="" style="width:100%;border-radius:14px">
            @endif
        </div>
    </div>
    <script type="application/ld+json" nonce="{{ \App\Core\Security\Csp::nonce() }}">{!! $schema !!}</script>
</article>
