<li class="qc-item" id="comment-{{ $item['id'] }}">
    @if ($avatars === 'gravatar' && $item['avatar'])
        <img class="qc-avatar" src="{{ $item['avatar'] }}" alt="" width="42" height="42" loading="lazy" referrerpolicy="no-referrer">
    @elseif ($avatars !== 'none')
        <span class="qc-avatar" style="background:hsl({{ $item['hue'] }} 45% 42%)" aria-hidden="true">{{ $item['initials'] }}</span>
    @endif
    <div class="qc-main">
        <div class="qc-meta">
            <span class="qc-name" dir="auto">{{ $item['name'] }}</span>
            @if ($item['staff'])<span class="qc-staff">{{ __('qalam-comments::messages.staff') }}</span>@endif
            <time class="qc-date" datetime="{{ $item['date'] }}">{{ $item['human'] }}</time>
        </div>
        <div class="qc-body" dir="auto">{!! $item['body'] !!}</div>
        @if ($open && $item['can_reply'] && ($user || ! $membersOnly))
            <button type="button" class="qc-reply-btn" data-qc-reply="{{ $item['id'] }}" data-qc-name="{{ $item['name'] }}">{{ __('qalam-comments::messages.reply') }}</button>
        @endif
        @if ($item['replies'] !== [])
            <ol class="qc-replies">
                @foreach ($item['replies'] as $reply)
                    @include('qalam-comments::item', ['item' => $reply])
                @endforeach
            </ol>
        @endif
    </div>
</li>
