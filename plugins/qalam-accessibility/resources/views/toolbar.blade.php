<div class="qa11y qa11y--{{ $position }}" data-q-dock="{{ $position }}" data-q-dock-order="5" style="--qa11y:{{ $color }}">
    <style>
        html.qa-t1{font-size:112.5%!important}
        html.qa-t2{font-size:125%!important}
        html.qa-t3{font-size:150%!important}
        html.qa-contrast body,html.qa-contrast body *:not(.qa11y,.qa11y *,img,svg,svg *,video,picture,iframe){background-color:#000!important;background-image:none!important;color:#fff!important;border-color:#fff!important;text-shadow:none!important;box-shadow:none!important}
        html.qa-contrast body a:not(.qa11y *),html.qa-contrast body a *:not(.qa11y *){color:#ffeb3b!important}
        html.qa-contrast body button:not(.qa11y *),html.qa-contrast body input:not(.qa11y *),html.qa-contrast body select:not(.qa11y *),html.qa-contrast body textarea:not(.qa11y *){border:1px solid #fff!important}
        html.qa-links body a:not(.qa11y *){text-decoration:underline!important;text-decoration-thickness:2px!important;text-underline-offset:3px!important;outline:1px dashed currentColor!important;outline-offset:2px}
        html.qa-font body,html.qa-font body *:not(.qa11y *,[class*=icon],[class*=Icon],i,svg *){font-family:Tahoma,Verdana,Arial,sans-serif!important}
        html.qa-still *,html.qa-still *::before,html.qa-still *::after{animation:none!important;transition:none!important;scroll-behavior:auto!important}
        html.qa-spacing body *:not(.qa11y *){line-height:1.9!important;word-spacing:.16em!important}
        html.qa-spacing[dir=ltr] body *:not(.qa11y *){letter-spacing:.04em!important}
        html.qa-spacing body p:not(.qa11y *){margin-bottom:1.4em!important}
        .qa11y{position:fixed;z-index:9990;font:15px/1.5 Tahoma,Arial,sans-serif;color:#111}
        .qa11y--start{inset-inline-start:16px}
        .qa11y--end{inset-inline-end:16px}
        .qa11y [hidden]{display:none!important}
        .qa11y__btn{width:48px;height:48px;border:0;border-radius:50%;background:var(--qa11y);color:#fff;cursor:pointer;display:grid;place-items:center;box-shadow:0 4px 14px rgba(0,0,0,.25)}
        .qa11y__btn:focus-visible,.qa11y__panel button:focus-visible{outline:3px solid #ffbf47;outline-offset:2px}
        .qa11y__btn svg{width:28px;height:28px}
        .qa11y__panel{position:absolute;bottom:58px;inset-inline-start:0;width:min(300px,calc(100vw - 32px));max-height:var(--q-dock-room,70vh);overflow:auto;background:#fff;color:#111;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.25);padding:14px}
        .qa11y--end .qa11y__panel{inset-inline-start:auto;inset-inline-end:0}
        .qa11y__head{display:flex;justify-content:space-between;align-items:center;margin:0 0 10px;font-weight:700;font-size:16px}
        .qa11y__close{border:0;background:transparent;font-size:22px;line-height:1;cursor:pointer;color:#111;padding:4px 8px}
        .qa11y__size{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;border:1px solid #d4d4d8;border-radius:10px;margin-bottom:8px}
        .qa11y__size div{display:flex;gap:6px}
        .qa11y__size button{width:38px;height:34px;border:1px solid #a1a1aa;border-radius:8px;background:#fff;color:#111;font-size:18px;font-weight:700;cursor:pointer}
        .qa11y__grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
        .qa11y__opt{display:flex;flex-direction:column;align-items:center;gap:4px;padding:10px 6px;border:1px solid #d4d4d8;border-radius:10px;background:#fff;color:#111;font:inherit;font-size:13px;cursor:pointer;text-align:center}
        .qa11y__opt[aria-pressed=true]{border-color:var(--qa11y);background:var(--qa11y);color:#fff}
        .qa11y__opt span{font-size:20px;line-height:1}
        .qa11y__reset{width:100%;margin-top:10px;padding:9px;border:0;border-radius:10px;background:#f4f4f5;color:#111;font:inherit;font-weight:700;cursor:pointer}
    </style>
    <button type="button" class="qa11y__btn" data-qa11y-toggle aria-expanded="false" aria-controls="qa11y-panel" aria-label="{{ __('qalam-accessibility::messages.open') }}" title="{{ __('qalam-accessibility::messages.open') }}">
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><circle cx="12" cy="4" r="2"/><path d="M19 8.5c0 .6-.4 1-1 1h-4v3.2l2.3 6.9a1 1 0 0 1-1.9.6L12.2 14h-.4l-2.2 6.2a1 1 0 0 1-1.9-.6L10 12.7V9.5H6a1 1 0 1 1 0-2h12c.6 0 1 .4 1 1z"/></svg>
    </button>
    <div class="qa11y__panel" id="qa11y-panel" data-q-dock-panel role="dialog" aria-label="{{ __('qalam-accessibility::messages.title') }}" hidden>
        <p class="qa11y__head">{{ __('qalam-accessibility::messages.title') }} <button type="button" class="qa11y__close" data-qa11y-close aria-label="{{ __('qalam-accessibility::messages.close') }}">×</button></p>
        <div class="qa11y__size">
            <span>{{ __('qalam-accessibility::messages.text_size') }}</span>
            <div><button type="button" data-qa11y-size="-1" aria-label="{{ __('qalam-accessibility::messages.smaller') }}">−</button><button type="button" data-qa11y-size="1" aria-label="{{ __('qalam-accessibility::messages.bigger') }}">+</button></div>
        </div>
        <div class="qa11y__grid">
            <button type="button" class="qa11y__opt" data-qa11y-opt="contrast" aria-pressed="false"><span aria-hidden="true">◐</span>{{ __('qalam-accessibility::messages.contrast') }}</button>
            <button type="button" class="qa11y__opt" data-qa11y-opt="links" aria-pressed="false"><span aria-hidden="true">🔗</span>{{ __('qalam-accessibility::messages.links') }}</button>
            <button type="button" class="qa11y__opt" data-qa11y-opt="font" aria-pressed="false"><span aria-hidden="true">Aa</span>{{ __('qalam-accessibility::messages.font') }}</button>
            <button type="button" class="qa11y__opt" data-qa11y-opt="spacing" aria-pressed="false"><span aria-hidden="true">↕</span>{{ __('qalam-accessibility::messages.spacing') }}</button>
            <button type="button" class="qa11y__opt" data-qa11y-opt="still" aria-pressed="false"><span aria-hidden="true">⏸</span>{{ __('qalam-accessibility::messages.still') }}</button>
        </div>
        <button type="button" class="qa11y__reset" data-qa11y-reset>{{ __('qalam-accessibility::messages.reset') }}</button>
    </div>
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function () {
            var KEY = 'qalam-a11y', OPTS = ['contrast', 'links', 'font', 'spacing', 'still'], root = document.documentElement;
            var box = document.currentScript.parentNode, panel = box.querySelector('[data-q-dock-panel]'), btn = box.querySelector('[data-qa11y-toggle]');
            var state;
            try { state = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { state = {}; }
            function apply() {
                root.classList.remove('qa-t1', 'qa-t2', 'qa-t3');
                var size = Math.max(0, Math.min(3, parseInt(state.size || 0, 10) || 0));
                if (size) root.classList.add('qa-t' + size);
                OPTS.forEach(function (o) {
                    root.classList.toggle('qa-' + o, !!state[o]);
                    var b = box.querySelector('[data-qa11y-opt="' + o + '"]');
                    if (b) b.setAttribute('aria-pressed', state[o] ? 'true' : 'false');
                });
                try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
            }
            function toggle(open) {
                panel.hidden = !open;
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) { var first = panel.querySelector('button'); if (first) first.focus(); } else { btn.focus(); }
            }
            btn.addEventListener('click', function () { toggle(panel.hidden); });
            box.querySelector('[data-qa11y-close]').addEventListener('click', function () { toggle(false); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) toggle(false); });
            box.querySelectorAll('[data-qa11y-size]').forEach(function (b) {
                b.addEventListener('click', function () { state.size = Math.max(0, Math.min(3, (parseInt(state.size || 0, 10) || 0) + parseInt(b.getAttribute('data-qa11y-size'), 10))); apply(); });
            });
            box.querySelectorAll('[data-qa11y-opt]').forEach(function (b) {
                b.addEventListener('click', function () { var o = b.getAttribute('data-qa11y-opt'); state[o] = !state[o]; apply(); });
            });
            box.querySelector('[data-qa11y-reset]').addEventListener('click', function () { state = {}; apply(); });
            apply();
        })();
    </script>
</div>
