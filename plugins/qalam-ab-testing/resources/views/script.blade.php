<script nonce="{{ \App\Core\Security\Csp::nonce() }}"@if ($gated) type="text/plain" data-qalam-consent="analytics"@endif>
(function () {
    var tests = @json($tests), prefixes = @json($prefixes), viewUrl = @json($view), convertUrl = @json($convert);
    function norm(p) { try { p = decodeURIComponent(p); } catch (e) {} p = '/' + p.replace(/^\/+|\/+$/g, ''); return p; }
    function read() {
        var m = document.cookie.match(/(?:^|;\s*)qalam_ab=([^;]+)/), v = m ? decodeURIComponent(m[1]) : '', parts = v.split('.'), map = {};
        (parts[1] || '').split('-').forEach(function (x) { var r = /^(\d+)([ab])$/.exec(x); if (r) map[r[1]] = r[2]; });
        return { id: /^[a-f0-9]{16}$/.test(parts[0]) ? parts[0] : null, map: map };
    }
    function write(s) {
        var list = [], live = {};
        tests.forEach(function (t) { live[t.i] = 1; });
        for (var k in s.map) if (live[k]) list.push(k + s.map[k]);
        document.cookie = 'qalam_ab=' + s.id + '.' + list.join('-') + ';path=/;max-age=7776000;samesite=lax' + (location.protocol === 'https:' ? ';secure' : '');
    }
    function newId() { var a = new Uint8Array(8); window.crypto.getRandomValues(a); return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
    function send(url, data) {
        var f = new FormData(); for (var k in data) f.append(k, data[k]);
        if (navigator.sendBeacon && navigator.sendBeacon(url, f)) return;
        if (window.fetch) fetch(url, { method: 'POST', body: f, keepalive: true, credentials: 'omit' }).catch(function () {});
    }
    function track(name, t, v) {
        var data = { experiment_id: 'ab-' + t.i, variant: v };
        if (typeof window.gtag === 'function') window.gtag('event', name, data);
        else if (window.dataLayer && window.dataLayer.push) window.dataLayer.push(Object.assign({ event: name }, data));
    }
    if (!window.crypto || !window.crypto.getRandomValues) return;
    function split(p) { p = norm(p); for (var i = 0; i < prefixes.length; i++) { var c = '/' + prefixes[i]; if (p === c || p.indexOf(c + '/') === 0) return { pre: c, path: norm(p.slice(c.length)) }; } return { pre: '', path: p }; }
    var loc = split(location.pathname), here = loc.path, s = read(), changed = false;
    if (!s.id) { s.id = newId(); changed = true; }
    for (var i = 0; i < tests.length; i++) {
        var t = tests[i], v = s.map[t.i];
        if (here === t.a || here === t.b) {
            if (!v) { v = here === t.b ? 'b' : (Math.random() * 100 < t.s ? 'b' : 'a'); s.map[t.i] = v; changed = true; }
            if (v === 'b' && here === t.a && t.b !== t.a) { write(s); location.replace((loc.pre && t.b === '/' ? loc.pre : loc.pre + t.b) + location.search + location.hash); return; }
            if (!(v === 'a' && here === t.b)) { send(viewUrl, { test: t.i, variant: v, visitor: s.id }); track('ab_view', t, v); }
        }
        if (v && t.g === 'page' && t.p && here === t.p) { send(convertUrl, { test: t.i, visitor: s.id }); track('ab_convert', t, v); }
    }
    if (changed) write(s);
})();
</script>
