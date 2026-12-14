@include('qalam-branches::styles')
<div class="qbr">
    <ul class="qbr-grid">
        @foreach ($branches as $branch)
            <li class="qbr-card">
                @if ($branch['image'])<img src="{{ $branch['image'] }}" alt="" loading="lazy">@endif
                <div class="qbr-card__body">
                    @if (! empty($embedded))<h3><a href="{{ $branch['url'] }}">{{ $branch['name'] }}</a></h3>@else<h2><a href="{{ $branch['url'] }}">{{ $branch['name'] }}</a></h2>@endif
                    <p class="qbr-place">{{ $branch['place'] }}</p>
                    @if (empty($embedded) && $branch['status'])<span class="qbr-badge {{ $branch['open'] ? 'qbr-badge--open' : '' }}">{{ $branch['status'] }}</span>@endif
                    @if ($branch['address'])<p class="qbr-address">{{ $branch['address'] }}</p>@endif
                    <div class="qbr-links">
                        @if ($branch['phone'])<a href="tel:{{ $branch['phone'] }}"><bdi dir="ltr">{{ $branch['phone'] }}</bdi></a>@endif
                        @if ($branch['whatsapp'])<a href="{{ $branch['whatsapp'] }}" rel="noopener" target="_blank">{{ __('qalam-branches::messages.whatsapp') }}</a>@endif
                        @if ($branch['directions'])<a href="{{ $branch['directions'] }}" rel="noopener" target="_blank">{{ __('qalam-branches::messages.directions') }}</a>@endif
                        <a href="{{ $branch['url'] }}">{{ __('qalam-branches::messages.details') }}</a>
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
    @if (! empty($embedded))<p><a href="{{ $all }}">{{ __('qalam-branches::messages.all_branches') }}</a></p>@endif
</div>
