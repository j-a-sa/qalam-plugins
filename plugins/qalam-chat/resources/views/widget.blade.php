<div class="qch qch--{{ $position }}" data-q-dock="{{ $position }}" data-q-dock-order="20" dir="{{ $dir }}" style="--qch:{{ $color }}">
    <style>
        [hidden]{display:none!important}
        .qch{position:fixed;bottom:1rem;z-index:9989;font-size:.95rem}
        .qch--left{left:1rem}.qch--right{right:1rem}
        body:has(#qalam-wa.qwa-left) .qch--left,body:has(#qalam-wa.qwa-right) .qch--right{bottom:5.6rem}
        .qch__bubble{width:3.4rem;height:3.4rem;border-radius:50%;border:0;background:var(--qch);color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.2);cursor:pointer;display:grid;place-items:center}
        .qch__bubble svg{width:26px;height:26px;fill:currentColor}
        .qch__bubble{position:relative}
        .qch__badge{position:absolute;top:-4px;inset-inline-end:-4px;min-width:20px;height:20px;padding:0 5px;box-sizing:border-box;border-radius:10px;background:#dc2626;color:#fff;font-size:12px;font-weight:700;line-height:20px;text-align:center}
        .qch__panel{position:absolute;bottom:4.2rem;width:min(360px,calc(100vw - 2rem));height:min(520px,calc(var(--q-dock-room,calc(100vh - 1rem)) - 4.6rem));background:var(--q-surface,#fff);color:var(--q-text,#111);border-radius:1rem;box-shadow:0 20px 50px rgba(0,0,0,.25);display:flex;flex-direction:column;overflow:hidden}
        .qch--left .qch__panel{left:0}.qch--right .qch__panel{right:0}
        @media (max-width:520px){.qch__panel{position:fixed;inset:0;width:auto;height:auto;max-height:none;border-radius:0;z-index:9999}}
        .qch__head{background:var(--qch);color:#fff;padding:.8rem 1rem;display:flex;justify-content:space-between;align-items:center;font-weight:700}
        .qch__head button{background:none;border:0;color:#fff;font-size:1.3rem;cursor:pointer}
        .qch__log{flex:1;overflow-y:auto;padding:1rem;display:flex;flex-direction:column;gap:.55rem}
        .qch__msg{max-width:85%;padding:.55rem .8rem;border-radius:.9rem;line-height:1.65;white-space:pre-wrap;overflow-wrap:anywhere}
        .qch__msg--visitor{align-self:flex-end;background:var(--qch);color:#fff;border-end-end-radius:.2rem}
        .qch__msg--bot,.qch__msg--staff{align-self:flex-start;background:rgba(0,0,0,.06);border-end-start-radius:.2rem}
        .qch__msg--system{align-self:center;font-size:.8rem;opacity:.65;background:none}
        .qch__src{display:block;margin-top:.4rem;font-size:.85rem}
        .qch__src a{display:block;color:var(--qch)}
        .qch__chips{display:flex;flex-wrap:wrap;gap:.4rem}
        .qch__chip{border:1px solid var(--qch);color:var(--qch);background:none;border-radius:1rem;padding:.3rem .7rem;font:inherit;font-size:.82rem;cursor:pointer;text-align:start}
        .qch__form{display:flex;gap:.4rem;padding:.6rem;border-top:1px solid rgba(0,0,0,.08)}
        .qch__form input{flex:1;min-width:0;padding:.6rem .75rem;border:1px solid rgba(0,0,0,.15);border-radius:.6rem;font:inherit;background:#fff;color:#111}
        .qch__form button,.qch__hand button{border:0;border-radius:.6rem;background:var(--qch);color:#fff;padding:0 .9rem;font:inherit;font-weight:700;cursor:pointer}
        .qch__hand{display:grid;gap:.4rem;padding:.6rem .8rem;background:rgba(0,0,0,.03)}
        .qch__hand input{padding:.5rem .7rem;border:1px solid rgba(0,0,0,.15);border-radius:.5rem;font:inherit}
        .qch__hand button{padding:.5rem}
        .qch__wa{padding:.55rem .8rem;border-bottom:1px solid rgba(0,0,0,.08);display:grid;gap:.3rem;font-size:.88rem}
        .qch__wa-title{font-weight:700;opacity:.8}
        .qch__wa a{display:flex;gap:.55rem;align-items:center;padding:.35rem .45rem;border-radius:.6rem;text-decoration:none;color:inherit}
        .qch__wa a:hover{background:rgba(0,0,0,.05)}
        .qch__wa-dot{width:30px;height:30px;border-radius:50%;background:#25D366;color:#fff;display:grid;place-items:center;flex:none;overflow:hidden;font-weight:700}
        .qch__wa-dot img{width:100%;height:100%;object-fit:cover}
        .qch__wa-note{font-size:.8rem;color:#92400e}
    </style>
    <div class="qch__panel" data-qch-panel data-q-dock-panel hidden role="dialog" aria-label="{{ $name }}">
        <div class="qch__head"><span dir="auto">{{ $name }}</span><button type="button" data-qch-close aria-label="{{ $labels['close'] }}">×</button></div>
        @if ($whatsapp)
            <div class="qch__wa" data-qch-wa>
                <div class="qch__wa-title">{{ __('qalam-chat::whatsapp.in_chat') }}</div>
                <div class="qch__wa-note" data-qch-wa-note hidden>{{ __('qalam-chat::whatsapp.offline_note') }}</div>
                @foreach ($whatsapp['agents'] as $agent)
                    <a data-phone="{{ $agent['phone'] }}" href="https://wa.me/{{ $agent['phone'] }}" target="_blank" rel="noopener">
                        <span class="qch__wa-dot">@if ($agent['photo'])<img src="{{ $agent['photo'] }}" alt="" loading="lazy">@else{{ mb_substr($agent['name'] ?: 'W', 0, 1) }}@endif</span>
                        <span><strong>{{ $agent['name'] ?: __('qalam-chat::whatsapp.support') }}</strong>@if ($agent['role']) · <span style="opacity:.7">{{ $agent['role'] }}</span>@endif</span>
                    </a>
                @endforeach
            </div>
            <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
                (function () {
                    var box = document.currentScript.previousElementSibling, hours = @json($whatsapp['hours']), offline = @json($whatsapp['offline']), tz = @json($whatsapp['timezone']), template = @json($whatsapp['message']);
                    var days = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'], keys = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                    function isOpen() {
                        if (!hours) return true;
                        try {
                            var map = {}; new Intl.DateTimeFormat('en-GB', {timeZone: tz, weekday: 'short', hour: '2-digit', minute: '2-digit', hour12: false}).formatToParts(new Date()).forEach(function (p) { map[p.type] = p.value; });
                            var i = keys.indexOf(map.weekday), now = (map.hour === '24' ? '00' : map.hour) + ':' + map.minute, today = hours[days[i]], prev = hours[days[(i + 6) % 7]];
                            var inRange = function (d) { return d && d.open && (d.to > d.from ? (now >= d.from && now < d.to) : now >= d.from); };
                            return !!(inRange(today) || (prev && prev.open && prev.to <= prev.from && now < prev.to));
                        } catch (e) { return true; }
                    }
                    if (!isOpen()) { if (offline === 'hide') { box.remove(); return; } box.querySelector('[data-qch-wa-note]').hidden = false; }
                    var text = template.replace(':page', document.title).replace(':url', location.href);
                    box.querySelectorAll('a[data-phone]').forEach(function (a) { a.href = 'https://wa.me/' + a.dataset.phone + '?text=' + encodeURIComponent(text); });
                })();
            </script>
        @endif
        <div class="qch__log" data-qch-log aria-live="polite"></div>
        <form class="qch__form" data-qch-form><input data-qch-input maxlength="1000" placeholder="{{ $labels['placeholder'] }}" aria-label="{{ $labels['placeholder'] }}" autocomplete="off"><button type="submit">{{ $labels['send'] }}</button></form>
    </div>
    <button type="button" class="qch__bubble" data-qch-open aria-label="{{ $labels['open'] }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-5 4v-4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm3 6a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/></svg><span class="qch__badge" data-qch-badge hidden></span></button>
    @if ($captcha !== '')
    <template id="qch-captcha">{!! $captcha !!}</template>
    @endif
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function () {
            var ep = @json($endpoints), t = @json($labels), greeting = @json($greeting), suggestions = @json($suggestions), locale = @json($locale);
            var root = document.currentScript.parentElement, panel = root.querySelector('[data-qch-panel]'), log = root.querySelector('[data-qch-log]');
            var form = root.querySelector('[data-qch-form]'), input = root.querySelector('[data-qch-input]');
            var badge = root.querySelector('[data-qch-badge]'), state = {token: null, last: 0, history: [], unread: 0}, timer = null, tick = 0;
            try { state = JSON.parse(sessionStorage.getItem('qch') || 'null') || state; } catch (e) {}
            function save() { try { sessionStorage.setItem('qch', JSON.stringify(state)); } catch (e) {} }
            function post(url, data) { return fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: JSON.stringify(Object.assign({locale: locale}, data))}).then(function (r) { return r.json(); }); }
            function add(m, store) {
                var div = document.createElement('div'); div.className = 'qch__msg qch__msg--' + m.role; div.textContent = m.body;
                if (m.sources && m.sources.length) { var s = document.createElement('span'); s.className = 'qch__src'; m.sources.forEach(function (x) { var a = document.createElement('a'); a.href = x.url; a.textContent = '↗ ' + x.title; s.appendChild(a); }); div.appendChild(s); }
                log.appendChild(div); log.scrollTop = log.scrollHeight;
                if (m.id) state.last = Math.max(state.last, m.id);
                if (store !== false) { state.history.push(m); state.history = state.history.slice(-40); save(); }
                if (m.handoff) handoff();
            }
            function chips() {
                if (!suggestions.length || state.history.length) return;
                var box = document.createElement('div'); box.className = 'qch__chips';
                suggestions.forEach(function (q) { var b = document.createElement('button'); b.type = 'button'; b.className = 'qch__chip'; b.textContent = q; b.addEventListener('click', function () { box.remove(); ask(q); }); box.appendChild(b); });
                log.appendChild(box);
            }
            function captcha(form, before) {
                var tpl = document.getElementById('qch-captcha'), box = tpl && tpl.content.querySelector('[data-qalam-captcha]');
                if (!box) return;
                form.insertBefore(box.cloneNode(true), before);
                if (window.QalamCaptcha) { window.QalamCaptcha.scan(); return; }
                var src = tpl.content.querySelector('script[src]');
                if (src && !document.getElementById('qch-captcha-js')) { var js = document.createElement('script'); js.id = 'qch-captcha-js'; js.src = src.getAttribute('src'); document.head.appendChild(js); }
            }
            function fields(form) { var data = {}; Array.prototype.forEach.call(form.querySelectorAll('[name]'), function (x) { data[x.name] = x.value; }); return data; }
            function handoff() {
                if (root.querySelector('.qch__hand')) return;
                var f = document.createElement('form'); f.className = 'qch__hand';
                f.innerHTML = '<strong></strong><input name="name" required maxlength="120"><input name="contact" required maxlength="160" dir="ltr"><button type="submit"></button>';
                f.querySelector('strong').textContent = t.talk_to_team; f.name.placeholder = t.your_name; f.contact.placeholder = t.your_contact; f.querySelector('button').textContent = t.submit;
                captcha(f, f.querySelector('button'));
                f.addEventListener('submit', function (e) {
                    e.preventDefault();
                    post(ep.handoff, Object.assign(fields(f), {token: state.token, name: f.name.value, contact: f.contact.value})).then(function (d) { if (d.ok) { f.remove(); add({role: 'system', body: d.message}); touch(); poll(); } else { if (window.QalamCaptcha) window.QalamCaptcha.reset(f); alert(d.message); } });
                });
                log.appendChild(f); log.scrollTop = log.scrollHeight;
            }
            function mark(n) {
                state.unread = n; save();
                badge.textContent = n > 9 ? '9+' : String(n); badge.hidden = !n;
                root.querySelector('[data-qch-open]').setAttribute('aria-label', n ? t.open + ' (' + n + ')' : t.open);
            }
            function touch() { state.seen = Date.now(); save(); }
            function poll() {
                if (!state.token || timer) return;
                timer = setInterval(function () {
                    tick++;
                    if (Date.now() - (state.seen || 0) > 1800000) { clearInterval(timer); timer = null; return; }
                    if (document.hidden || (panel.hidden && tick % 3)) return;
                    post(ep.poll, {token: state.token, after: state.last}).then(function (d) {
                        var fresh = d.messages || [];
                        if (fresh.length) touch();
                        fresh.forEach(function (m) {
                            if (log.childElementCount) { add(m); return; }
                            if (m.id) state.last = Math.max(state.last, m.id);
                            state.history.push(m); state.history = state.history.slice(-40); save();
                        });
                        if (fresh.length && panel.hidden) mark((state.unread || 0) + fresh.length);
                    });
                }, 10000);
            }
            function ask(text) {
                touch();
                add({role: 'visitor', body: text});
                var typing = document.createElement('div'); typing.className = 'qch__msg qch__msg--system'; typing.textContent = t.typing; log.appendChild(typing);
                post(ep.send, {token: state.token, message: text, page: location.pathname})
                    .then(function (d) {
                        typing.remove();
                        if (!d.ok) { add({role: 'system', body: d.message || t.network}, false); return; }
                        state.token = d.token; state.last = Math.max(state.last, d.last || 0); save();
                        if (!d.replies.length) add({role: 'system', body: t.waiting}, false);
                        d.replies.forEach(function (m) { add(m); });
                        poll();
                    })
                    .catch(function () { typing.remove(); add({role: 'system', body: t.network}, false); });
            }
            function open() {
                panel.hidden = false;
                if (!log.childElementCount) { add({role: 'bot', body: greeting}, false); state.history.forEach(function (m) { add(m, false); }); chips(); }
                input.focus(); mark(0); touch(); poll();
            }
            root.querySelector('[data-qch-open]').addEventListener('click', function () { panel.hidden ? open() : (panel.hidden = true); });
            root.querySelector('[data-qch-close]').addEventListener('click', function () { panel.hidden = true; });
            form.addEventListener('submit', function (e) { e.preventDefault(); var v = input.value.trim(); if (!v) return; input.value = ''; ask(v); });
            mark(state.unread || 0); poll();
        })();
    </script>
</div>
