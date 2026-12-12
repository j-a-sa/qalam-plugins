<div id="qalam-wa" data-q-dock="{{ $position }}" data-q-dock-order="10" class="qwa qwa-{{ $position }} {{ $mobile ? '' : 'qwa-no-mobile' }} {{ $desktop ? '' : 'qwa-no-desktop' }}" dir="{{ $dir }}" hidden>
    <style>
        [hidden]{display:none!important}
        #qalam-wa{position:fixed;bottom:20px;z-index:9990;font-family:inherit}
        #qalam-wa.qwa-right{right:20px}#qalam-wa.qwa-left{left:20px}
        #qalam-wa .qwa-btn{display:flex;align-items:center;gap:.5rem;border:0;border-radius:999px;padding:.8rem;background:{{ $color }};color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.18);cursor:pointer;font:inherit;font-weight:600}
        #qalam-wa .qwa-btn svg{width:28px;height:28px;flex:none}
        #qalam-wa .qwa-btn span{padding-inline-end:.4rem}
        #qalam-wa .qwa-panel{position:absolute;bottom:72px;width:min(340px,calc(100vw - 40px));background:#fff;color:#1d1d1f;border-radius:16px;box-shadow:0 16px 40px rgba(0,0,0,.2);overflow:hidden}
        #qalam-wa.qwa-right .qwa-panel{right:0}#qalam-wa.qwa-left .qwa-panel{left:0}
        #qalam-wa .qwa-head{background:{{ $color }};color:#fff;padding:1rem 1.1rem;font-size:.95rem;line-height:1.6}
        #qalam-wa .qwa-list{padding:.5rem;display:grid;gap:.25rem;max-height:min(340px,calc(var(--q-dock-room,100vh) - 220px));overflow:auto}
        #qalam-wa .qwa-agent{display:flex;gap:.75rem;align-items:center;padding:.65rem;border-radius:12px;text-decoration:none;color:inherit}
        #qalam-wa .qwa-agent:hover{background:#f3f4f6}
        #qalam-wa .qwa-avatar{width:42px;height:42px;border-radius:50%;background:#e5e7eb;display:grid;place-items:center;font-weight:700;overflow:hidden;flex:none}
        #qalam-wa .qwa-avatar img{width:100%;height:100%;object-fit:cover}
        #qalam-wa .qwa-role{font-size:.8rem;opacity:.65}
        #qalam-wa .qwa-note{font-size:.8rem;padding:.6rem 1rem;background:#fffbeb;color:#92400e}
        @media (max-width:767px){#qalam-wa.qwa-no-mobile{display:none!important}}
        @media (min-width:768px){#qalam-wa.qwa-no-desktop{display:none!important}}
    </style>
    <div class="qwa-panel" data-q-dock-panel hidden>
        <div class="qwa-head">{{ $greeting }}</div>
        <div class="qwa-note" hidden>{{ __('qalam-chat::whatsapp.offline_note') }}</div>
        <div class="qwa-list">
            @foreach ($agents as $agent)
                <a class="qwa-agent" data-phone="{{ $agent['phone'] }}" href="https://wa.me/{{ $agent['phone'] }}" target="_blank" rel="noopener">
                    <span class="qwa-avatar">
                        @if ($agent['photo'])<img src="{{ $agent['photo'] }}" alt="" loading="lazy">@else{{ mb_substr($agent['name'] ?: '؟', 0, 1) }}@endif
                    </span>
                    <span><strong>{{ $agent['name'] ?: __('qalam-chat::whatsapp.support') }}</strong>@if ($agent['role'])<div class="qwa-role">{{ $agent['role'] }}</div>@endif</span>
                </a>
            @endforeach
        </div>
    </div>
    <button type="button" class="qwa-btn" aria-label="{{ __('qalam-chat::whatsapp.open') }}">
        <svg viewBox="0 0 32 32" aria-hidden="true"><path fill="currentColor" d="M16.04 3C9.4 3 4 8.36 4 14.97c0 2.11.56 4.17 1.62 5.98L4 29l8.27-1.58a12.1 12.1 0 0 0 3.77.6C22.66 28.02 28 22.65 28 16.04 28 8.36 22.65 3 16.04 3Zm0 22.86c-1.17 0-2.32-.2-3.41-.6l-.24-.09-4.91.94.98-4.76-.16-.25a9.8 9.8 0 0 1-1.52-5.13c0-5.43 4.4-9.85 9.83-9.85 5.42 0 9.83 4.42 9.83 9.85 0 5.45-4.41 9.89-9.83 9.89Zm5.4-7.37c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.65.07-.3-.15-1.25-.46-2.38-1.47-.88-.79-1.47-1.76-1.65-2.06-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.27.49 1.7.63.71.23 1.36.2 1.88.12.57-.09 1.75-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35Z"/></svg>
        @if ($label !== '')<span>{{ $label }}</span>@endif
    </button>
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function () {
            var root = document.getElementById('qalam-wa');
            if (!root || root.dataset.ready) return;
            root.dataset.ready = '1';
            var hours = @json($hours), offline = @json($offline), tz = @json($timezone), template = @json($message);
            var days = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];
            function isOpen() {
                if (!hours) return true;
                try {
                    var parts = new Intl.DateTimeFormat('en-GB', {timeZone: tz, weekday: 'short', hour: '2-digit', minute: '2-digit', hour12: false}).formatToParts(new Date());
                    var map = {}; parts.forEach(function (p) { map[p.type] = p.value; });
                    var day = days[['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(map.weekday)];
                    var now = (map.hour === '24' ? '00' : map.hour) + ':' + map.minute, today = hours[day];
                    var inRange = function (d) { return d && d.open && (d.to > d.from ? (now >= d.from && now < d.to) : now >= d.from); };
                    var keys = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                    var prev = hours[days[(keys.indexOf(map.weekday) + 6) % 7]];
                    var spill = prev && prev.open && prev.to <= prev.from && now < prev.to;
                    return !!(inRange(today) || spill);
                } catch (e) { return true; }
            }
            var open = isOpen();
            if (!open && offline === 'hide') return;
            if (!open) root.querySelector('.qwa-note').hidden = false;
            var text = template.replace(':page', document.title).replace(':url', location.href);
            root.querySelectorAll('.qwa-agent').forEach(function (a) { a.href = 'https://wa.me/' + a.dataset.phone + '?text=' + encodeURIComponent(text); });
            var agents = root.querySelectorAll('.qwa-agent'), panel = root.querySelector('.qwa-panel');
            root.querySelector('.qwa-btn').addEventListener('click', function () {
                if (agents.length === 1) { window.open(agents[0].href, '_blank', 'noopener'); return; }
                panel.hidden = !panel.hidden;
            });
            root.hidden = false;
        })();
    </script>
</div>
