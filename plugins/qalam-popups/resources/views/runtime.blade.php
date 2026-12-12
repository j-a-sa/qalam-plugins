<style>
    .qpp-overlay{position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:90;display:flex;align-items:center;justify-content:center;padding:1rem;animation:qpp-fade .2s}
    .qpp{position:relative;background:var(--q-surface,#fff);color:var(--q-text,#111);border-radius:1rem;box-shadow:0 20px 50px rgba(0,0,0,.25);max-width:440px;width:100%;max-height:calc(100vh - 2rem);max-height:calc(100dvh - 2rem);overflow:auto;text-align:center}
    .qpp--slide{position:fixed;bottom:1rem;inset-inline-end:1rem;z-index:90;max-width:360px;width:calc(100% - 2rem);animation:qpp-up .3s}
    .qpp--bar{position:fixed;top:0;inset-inline:0;z-index:90;max-width:none;border-radius:0;display:flex;align-items:center;justify-content:center;gap:1rem;padding:.6rem 3rem;flex-wrap:wrap;text-align:start}
    .qpp img{width:100%;max-height:200px;object-fit:cover;display:block}
    .qpp__body{padding:1.4rem 1.4rem 1.5rem}
    .qpp--bar .qpp__body{padding:0;display:flex;gap:1rem;align-items:center;flex-wrap:wrap}
    .qpp h3{margin:0 0 .4rem;font-size:1.25rem}
    .qpp--bar h3{font-size:1rem;margin:0}
    .qpp p{margin:0 0 1rem;opacity:.85;line-height:1.7}
    .qpp--bar p{margin:0}
    .qpp form{display:flex;gap:.5rem;flex-wrap:wrap}
    .qpp input[type=email]{flex:1 1 180px;padding:.65rem .8rem;border:1px solid rgba(0,0,0,.18);border-radius:.55rem;font:inherit;color:#111;background:#fff}
    .qpp__btn{display:inline-flex;justify-content:center;padding:.65rem 1.3rem;border:0;border-radius:.55rem;background:var(--qpp-color,var(--q-primary,#0f3d3e));color:#fff;font:inherit;font-weight:700;cursor:pointer;text-decoration:none}
    .qpp__close{position:absolute;top:.4rem;inset-inline-end:.5rem;width:2rem;height:2rem;border:0;border-radius:50%;background:rgba(255,255,255,.85);color:#111;font-size:1.3rem;line-height:1;cursor:pointer}
    .qpp__coupon{display:inline-block;padding:.5rem 1rem;border:2px dashed var(--qpp-color,var(--q-primary,#0f3d3e));border-radius:.5rem;font-weight:800;letter-spacing:.08em;margin-inline-end:.5rem}
    .qpp__msg{font-size:.9rem;margin-top:.6rem}
    .qpp-hp{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap}
    @keyframes qpp-fade{from{opacity:0}}@keyframes qpp-up{from{transform:translateY(20px);opacity:0}}
</style>
@if ($captcha !== '')
<template id="qpp-captcha">{!! $captcha !!}</template>
@endif
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
    (function () {
        var popups = @json($popups), ep = @json($endpoints), t = @json($labels), locale = @json($locale), dir = @json($dir);
        var path = location.pathname;
        try { path = decodeURIComponent(path); } catch (e) {}
        path = path.replace(/\/+$/, '') || '/';
        var now = Date.now() / 1000, shown = false;
        function glob(p) { p = p.replace(/\/+$/, '') || '/'; return new RegExp('^' + p.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*') + '$'); }
        function matches(list) { return list.some(function (p) { return glob(p).test(path); }); }
        function device() { var w = innerWidth; return w <= 640 ? 'mobile' : (w <= 1024 ? 'tablet' : 'desktop'); }
        function seen(p) { try { if (p.days === 0) return !!sessionStorage.getItem('qpp-' + p.id); var at = +localStorage.getItem('qpp-' + p.id) || 0; return at && Date.now() - at < p.days * 864e5; } catch (e) { return false; } }
        function mark(p) { try { (p.days === 0 ? sessionStorage : localStorage).setItem('qpp-' + p.id, Date.now()); } catch (e) {} }
        function send(url, data) { var body = JSON.stringify(data); if (navigator.sendBeacon) navigator.sendBeacon(url, new Blob([body], {type: 'application/json'})); else fetch(url, {method: 'POST', body: body, headers: {'Content-Type': 'application/json'}, keepalive: true}); }
        function captcha(form, before) {
            var tpl = document.getElementById('qpp-captcha'), box = tpl && tpl.content.querySelector('[data-qalam-captcha]');
            if (!box) return;
            form.insertBefore(box.cloneNode(true), before);
            if (window.QalamCaptcha) { window.QalamCaptcha.scan(); return; }
            var src = tpl.content.querySelector('script[src]');
            if (src && !document.getElementById('qpp-captcha-js')) { var js = document.createElement('script'); js.id = 'qpp-captcha-js'; js.src = src.getAttribute('src'); document.head.appendChild(js); }
        }
        function fields(form) { var data = {}; Array.prototype.forEach.call(form.querySelectorAll('[name]'), function (f) { if (f.name !== '_website') data[f.name] = f.value; }); return data; }
        function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text) e.textContent = text; return e; }
        function eligible(p) {
            if (p.from && p.from > now) return false;
            if (p.to && p.to <= now) return false;
            if (p.include.length && !matches(p.include)) return false;
            if (p.exclude.length && matches(p.exclude)) return false;
            if (p.devices.length && p.devices.indexOf(device()) < 0) return false;
            return !seen(p);
        }
        function show(p) {
            if (shown) return; shown = true; mark(p); send(ep.event, {id: p.id, type: 'view'});
            var box = el('div', 'qpp qpp--' + p.layout), body = el('div', 'qpp__body'), overlay = null;
            box.setAttribute('dir', dir); if (p.layout === 'slide') { box.setAttribute('data-q-dock', 'end'); box.setAttribute('data-q-dock-order', '40'); } if (p.layout === 'bar') box.setAttribute('data-q-dock', 'top'); box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', p.layout === 'modal' ? 'true' : 'false');
            if (p.color) box.style.setProperty('--qpp-color', p.color);
            if (p.layout === 'bar' && p.color) { box.style.background = p.color; box.style.color = '#fff'; }
            function close() { (overlay || box).remove(); document.removeEventListener('keydown', esc); }
            function esc(e) { if (e.key === 'Escape') close(); }
            var x = el('button', 'qpp__close', '×'); x.type = 'button'; x.setAttribute('aria-label', t.close); x.addEventListener('click', close);
            box.appendChild(x);
            if (p.image && p.layout !== 'bar') { var img = el('img'); img.src = p.image; img.alt = ''; box.appendChild(img); }
            if (p.title) { var h = el('h3', '', p.title); h.dir = 'auto'; body.appendChild(h); }
            if (p.body) { var para = el('p', '', p.body); para.dir = 'auto'; body.appendChild(para); }
            var msg = el('div', 'qpp__msg'); msg.hidden = true;
            if (p.goal === 'email') {
                var form = el('form'), input = el('input'), hp = el('input'), btn = el('button', 'qpp__btn', p.button || t.subscribe);
                input.type = 'email'; input.required = true; input.placeholder = t.email; input.dir = 'ltr'; input.setAttribute('aria-label', t.email);
                hp.name = '_website'; hp.className = 'qpp-hp'; hp.tabIndex = -1; hp.setAttribute('aria-hidden', 'true');
                btn.type = 'submit'; form.appendChild(input); form.appendChild(hp); form.appendChild(btn); captcha(form, btn);
                form.addEventListener('submit', function (e) {
                    e.preventDefault(); btn.disabled = true;
                    fetch(ep.lead, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: JSON.stringify(Object.assign(fields(form), {popup: p.id, email: input.value, _website: hp.value, locale: locale, page: location.pathname}))})
                        .then(function (r) { return r.json(); })
                        .then(function (d) { msg.textContent = d.message || ''; msg.hidden = false; if (d.ok) { form.remove(); setTimeout(close, 2500); } else if (window.QalamCaptcha) { window.QalamCaptcha.reset(form); } })
                        .catch(function () { msg.textContent = t.error; msg.hidden = false; })
                        .finally(function () { btn.disabled = false; });
                });
                body.appendChild(form);
            } else if (p.goal === 'coupon' && p.coupon) {
                var code = el('span', 'qpp__coupon', p.coupon), copy = el('button', 'qpp__btn', p.button || t.copy); copy.type = 'button';
                copy.addEventListener('click', function () { if (navigator.clipboard) navigator.clipboard.writeText(p.coupon); copy.textContent = t.copied; send(ep.event, {id: p.id, type: 'convert'}); });
                body.appendChild(code); body.appendChild(copy);
            } else if (p.goal === 'link' && p.link) {
                var a = el('a', 'qpp__btn', p.button || t.go); a.href = p.link;
                a.addEventListener('click', function () { send(ep.event, {id: p.id, type: 'convert'}); });
                body.appendChild(a);
            }
            body.appendChild(msg); box.appendChild(body);
            if (p.layout === 'modal') { overlay = el('div', 'qpp-overlay'); overlay.appendChild(box); overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); }); document.body.appendChild(overlay); }
            else document.body.appendChild(box);
            document.addEventListener('keydown', esc);
            var focus = box.querySelector('input,a.qpp__btn,button.qpp__btn'); if (focus && p.layout === 'modal') focus.focus({preventScroll: true});
        }
        function arm(p) {
            if (p.trigger === 'load') return show(p);
            if (p.trigger === 'delay') return setTimeout(function () { show(p); }, Math.max(0, p.value) * 1000);
            if (p.trigger === 'scroll') {
                var onScroll = function () { var h = document.documentElement; if ((h.scrollTop + innerHeight) / h.scrollHeight * 100 >= Math.min(100, p.value || 50)) { removeEventListener('scroll', onScroll); show(p); } };
                return addEventListener('scroll', onScroll, {passive: true});
            }
            if (p.trigger === 'exit') {
                if (device() !== 'desktop') return setTimeout(function () { show(p); }, 20000);
                document.addEventListener('mouseout', function onOut(e) { if (!e.relatedTarget && e.clientY <= 0) { document.removeEventListener('mouseout', onOut); show(p); } });
            }
        }
        var chosen = popups.filter(eligible)[0];
        if (chosen) arm(chosen);
    })();
</script>
