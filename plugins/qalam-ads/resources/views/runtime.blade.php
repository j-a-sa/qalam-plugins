<style>
    .qalam-ad{margin:1.25rem auto;text-align:center;max-width:var(--q-wide-width,1120px)}
    .qalam-ad:empty{display:none}
    .qalam-ad img{max-width:100%;height:auto;display:inline-block;border-radius:.4rem}
    .qalam-ad__label{display:block;font-size:.7rem;opacity:.55;margin-bottom:.25rem;letter-spacing:.03em}
</style>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
    (function () {
        var beacon = @json($beacon), seen = [];
        function pick(list) {
            var now = Date.now() / 1000;
            list = list.filter(function (a) { return (!a.from || a.from <= now) && (!a.to || a.to > now); });
            if (!list.length) return null;
            var total = list.reduce(function (s, a) { return s + (a.w || 1); }, 0), r = Math.random() * total;
            for (var i = 0; i < list.length; i++) { r -= (list[i].w || 1); if (r <= 0) return list[i]; }
            return list[list.length - 1];
        }
        // HTML/script ads may set third-party cookies: with a consent banner present they wait for marketing consent.
        function allowed() { var c = window.qalamConsent; return !c || typeof c.has !== 'function' || c.has('marketing'); }
        function render(slot) {
            if (slot.getAttribute('data-qalam-ad-done')) return;
            var list;
            try { list = JSON.parse(slot.getAttribute('data-qalam-ad') || '[]'); } catch (e) { return; }
            if (!allowed()) list = list.filter(function (a) { return a.type !== 'html'; });
            var ad = pick(list);
            if (!ad) return;
            slot.setAttribute('data-qalam-ad-done', '1');
            var label = slot.getAttribute('data-label');
            if (label) { var l = document.createElement('span'); l.className = 'qalam-ad__label'; l.textContent = label; slot.appendChild(l); }
            if (ad.type === 'html') {
                var box = document.createElement('div');
                box.innerHTML = ad.html;
                box.querySelectorAll('script').forEach(function (old) { var s = document.createElement('script'); Array.prototype.forEach.call(old.attributes, function (a) { s.setAttribute(a.name, a.value); }); s.text = old.text; old.replaceWith(s); });
                slot.appendChild(box);
            } else if (ad.img) {
                var pic = document.createElement('picture');
                if (ad.mimg) { var src = document.createElement('source'); src.media = '(max-width: 640px)'; src.srcset = ad.mimg; pic.appendChild(src); }
                var img = document.createElement('img'); img.src = ad.img; img.alt = ad.alt || ''; img.loading = 'lazy'; pic.appendChild(img);
                if (ad.href) {
                    var a = document.createElement('a'); a.href = ad.href; a.rel = 'sponsored nofollow noopener';
                    if (ad.blank) a.target = '_blank';
                    a.appendChild(pic); slot.appendChild(a);
                } else { slot.appendChild(pic); }
            }
            seen.push(ad.id);
        }
        function run() {
            seen = [];
            document.querySelectorAll('[data-qalam-ad]').forEach(render);
            if (beacon && seen.length) {
                var body = JSON.stringify({ids: seen.slice(0, 10)});
                if (navigator.sendBeacon) navigator.sendBeacon(beacon, new Blob([body], {type: 'application/json'}));
                else fetch(beacon, {method: 'POST', body: body, headers: {'Content-Type': 'application/json'}, keepalive: true});
            }
        }
        document.addEventListener('qalam:consent', function () { if (allowed()) run(); });
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
    })();
</script>
