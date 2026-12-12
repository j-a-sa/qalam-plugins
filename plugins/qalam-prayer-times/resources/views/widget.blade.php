<div class="qalam-prayer qp-{{ $layout }}" data-endpoint="{{ $endpoint }}" data-city="{{ $city }}" data-lang="{{ app()->getLocale() }}" dir="{{ $dir }}">
    <style>
        .qalam-prayer{font-variant-numeric:tabular-nums}
        .qalam-prayer.qp-card{border:1px solid rgba(0,0,0,.1);border-radius:1rem;padding:1.1rem 1.25rem;margin:1.5rem 0;background:#fff;max-width:520px}
        .qalam-prayer .qp-head{display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;margin-bottom:.75rem}
        .qalam-prayer .qp-date{font-size:.85rem;opacity:.7}
        .qalam-prayer select{font:inherit;padding:.3rem .5rem;border-radius:.5rem;border:1px solid rgba(0,0,0,.15);background:#fff}
        .qalam-prayer .qp-list{display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem}
        .qalam-prayer .qp-item{padding:.6rem;border-radius:.65rem;background:rgba(0,0,0,.03);text-align:center}
        .qalam-prayer .qp-item strong{display:block;font-size:1.15rem}
        .qalam-prayer .qp-item.qp-next{background:var(--q-primary,#0f3d3e);color:#fff}
        .qalam-prayer .qp-next-line{margin-top:.75rem;font-size:.9rem}
        .qalam-prayer.qp-bar{display:flex;gap:1rem;flex-wrap:wrap;justify-content:center;align-items:center;padding:.6rem 0;font-size:.85rem}
        .qalam-prayer.qp-bar .qp-list{display:flex;gap:1rem;flex-wrap:wrap}
        .qalam-prayer.qp-bar .qp-item{background:none;padding:0}
        .qalam-prayer.qp-bar .qp-item strong{display:inline;font-size:inherit;margin-inline-start:.25rem}
        .qalam-prayer.qp-bar .qp-item.qp-next{background:none;color:inherit;text-decoration:underline}
        .qalam-prayer.qp-bar .qp-head,.qalam-prayer.qp-bar .qp-next-line{margin:0}
        @media(max-width:480px){.qalam-prayer .qp-list{grid-template-columns:repeat(2,1fr)}}
    </style>
    <div class="qp-head">
        <strong class="qp-city"></strong>
        @if ($layout === 'card')
            <select aria-label="{{ __('qalam-prayer-times::messages.city') }}">
                @foreach ($cities as $key => $name)<option value="{{ $key }}" @selected($key === $city)>{{ $name }}</option>@endforeach
            </select>
        @endif
        <span class="qp-date"></span>
    </div>
    <div class="qp-list" aria-live="polite"></div>
    <div class="qp-next-line"></div>
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function () {
            var scripts = document.getElementsByTagName('script'), root = scripts[scripts.length - 1].closest('.qalam-prayer');
            if (!root || root.dataset.ready) return;
            root.dataset.ready = '1';
            var store = 'qalam-prayer-city', timer = null, sel = root.querySelector('select');
            var t = {next: @json(__('qalam-prayer-times::messages.next')), remaining: @json(__('qalam-prayer-times::messages.remaining'))};
            function pad(n) { return (n < 10 ? '0' : '') + n; }
            function render(data) {
                root.querySelector('.qp-city').textContent = data.city;
                root.querySelector('.qp-date').textContent = data.hijri;
                var now = Date.now(), next = null, list = root.querySelector('.qp-list');
                list.innerHTML = '';
                data.prayers.forEach(function (p) {
                    var at = new Date(p.iso).getTime();
                    if (!next && p.key !== 'sunrise' && at > now) next = {p: p, at: at};
                    var el = document.createElement('div'); el.className = 'qp-item'; el.dataset.key = p.key;
                    el.appendChild(document.createTextNode(p.name));
                    var s = document.createElement('strong'); s.textContent = p.time; el.appendChild(s);
                    list.appendChild(el);
                });
                clearInterval(timer);
                var line = root.querySelector('.qp-next-line');
                if (!next && data.next_fajr) next = {p: data.prayers[0], at: new Date(data.next_fajr).getTime()};
                if (!next) { line.textContent = ''; return; }
                list.querySelector('[data-key="' + next.p.key + '"]').classList.add('qp-next');
                function tick() {
                    var left = Math.max(0, Math.floor((next.at - Date.now()) / 1000));
                    if (left === 0) { clearInterval(timer); load(); return; }
                    line.textContent = t.next + ' ' + next.p.name + ' — ' + t.remaining + ' ' + Math.floor(left / 3600) + ':' + pad(Math.floor(left % 3600 / 60)) + ':' + pad(left % 60);
                }
                tick(); timer = setInterval(tick, 1000);
            }
            function load() {
                var city = sel ? (localStorage.getItem(store) || root.dataset.city) : root.dataset.city;
                if (sel) sel.value = city;
                fetch(root.dataset.endpoint + '?city=' + encodeURIComponent(city) + '&lang=' + root.dataset.lang).then(function (r) { return r.json(); }).then(render).catch(function () {});
            }
            if (sel) sel.addEventListener('change', function () { try { localStorage.setItem(store, sel.value); } catch (e) {} load(); });
            load();
        })();
    </script>
</div>
