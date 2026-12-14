<div id="qalam-push" class="qpush" data-q-dock="bar" data-q-dock-order="25" role="dialog" aria-live="polite" aria-label="{{ __('qalam-push::messages.prompt_label') }}" style="--qpush:{{ $color }}" hidden>
    <style>
        [hidden]{display:none!important}
        .qpush{position:fixed;inset-inline:0;bottom:0;z-index:46;display:flex;flex-wrap:wrap;justify-content:center;gap:.6rem 1rem;align-items:center;padding:.75rem 1rem;background:#111827;color:#fff;font-size:.95rem;line-height:1.5}
        .qpush__text{margin:0;display:flex;gap:.5rem;align-items:center}
        .qpush__text svg{flex:none}
        .qpush__actions{display:flex;gap:.5rem}
        .qpush button{font:inherit;border-radius:999px;padding:.4rem 1.1rem;cursor:pointer;border:1px solid rgba(255,255,255,.35);background:transparent;color:#fff}
        .qpush .qpush__yes{background:var(--qpush);border-color:var(--qpush);font-weight:700}
        .qpush button:focus-visible{outline:2px solid #fff;outline-offset:2px}
    </style>
    <p class="qpush__text"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg><span>{{ $text }}</span></p>
    <div class="qpush__actions">
        <button type="button" class="qpush__yes" data-qpush-yes>{{ __('qalam-push::messages.allow') }}</button>
        <button type="button" data-qpush-no>{{ __('qalam-push::messages.later') }}</button>
    </div>
</div>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
    (function () {
        var box = document.getElementById('qalam-push');
        if (!box || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window) || !window.isSecureContext) return;
        var key = @json($key), worker = @json($worker), endpoint = @json($subscribe), locale = @json($locale), delay = {{ $delay }}, snooze = {{ $snooze }}, store = 'qalam-push';
        function read() { try { return localStorage.getItem(store); } catch (e) { return null; } }
        function write(v) { try { localStorage.setItem(store, v); } catch (e) {} }
        function bytes(b64) { var s = atob((b64 + '==='.slice((b64.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/')), out = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) out[i] = s.charCodeAt(i); return out; }
        function subscribe() {
            return navigator.serviceWorker.register(worker, {scope: '/'}).then(function () { return navigator.serviceWorker.ready; }).then(function (reg) {
                return reg.pushManager.getSubscription().then(function (sub) { return sub || reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: bytes(key)}); });
            }).then(function (sub) {
                var j = sub.toJSON();
                return fetch(endpoint, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: JSON.stringify({endpoint: j.endpoint, keys: j.keys, locale: locale})});
            }).then(function (r) { if (r.ok) write('on:' + key.slice(0, 12)); }).catch(function () {});
        }
        var state = read() || '';
        if (Notification.permission === 'granted') { if (state !== 'on:' + key.slice(0, 12)) subscribe(); return; }
        if (Notification.permission === 'denied' || /^\d+$/.test(state) && Date.now() - parseInt(state, 10) < snooze * 864e5) return;
        setTimeout(function () { box.hidden = false; }, delay * 1000);
        box.querySelector('[data-qpush-no]').addEventListener('click', function () { box.hidden = true; write(String(Date.now())); });
        box.querySelector('[data-qpush-yes]').addEventListener('click', function () {
            box.hidden = true;
            Notification.requestPermission().then(function (p) { if (p === 'granted') subscribe(); else write(String(Date.now())); });
        });
    })();
</script>
