<div class="qalam-newsletter qn-{{ $variant }}" id="{{ $uid }}" dir="{{ $dir }}">
    <style>
        [hidden]{display:none!important}
        .qalam-newsletter{border-radius:.9rem;padding:1.4rem;background:rgba(0,0,0,.035);margin:1.5rem 0}
        .qalam-newsletter.qn-footer{background:rgba(255,255,255,.07);margin:0 0 1.5rem;max-width:620px}
        .qalam-newsletter h3{margin:0 0 .3rem;font-size:1.15rem}
        .qalam-newsletter p{margin:0 0 .9rem;opacity:.8}
        .qalam-newsletter form{display:flex;gap:.5rem;flex-wrap:wrap}
        .qalam-newsletter input[type=email],.qalam-newsletter input[type=text]{flex:1 1 200px;min-width:0;padding:.65rem .8rem;border:1px solid rgba(0,0,0,.18);border-radius:.55rem;font:inherit;background:#fff;color:#111}
        .qalam-newsletter button{padding:.65rem 1.3rem;border:0;border-radius:.55rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:600;cursor:pointer}
        .qalam-newsletter.qn-footer button{background:var(--q-accent,#c9a227);color:#111}
        .qalam-newsletter button[disabled]{opacity:.6}
        .qalam-newsletter .qn-hp{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap}
        .qalam-newsletter .qn-msg{flex-basis:100%;margin:.4rem 0 0;font-size:.92rem}
        .qalam-newsletter .qn-privacy{margin:.7rem 0 0;font-size:.8rem;opacity:.7}
    </style>
    @if ($title !== '')<h3>{{ $title }}</h3>@endif
    @if ($text !== '')<p>{{ $text }}</p>@endif
    <form method="post" action="{{ $action }}" data-qn-form novalidate>
        <input type="hidden" name="_t" value="{{ $token }}">
        <input type="hidden" name="locale" value="{{ $locale }}">
        <input type="hidden" name="source" value="{{ $variant }}">
        @if (($tags ?? '') !== '')
            <input type="hidden" name="tags" value="{{ $tags }}">
            <input type="hidden" name="tags_sig" value="{{ $tagsSignature }}">
        @endif
        <div class="qn-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
        <label class="qn-hp" for="{{ $uid }}-email">{{ __('qalam-newsletter::messages.email') }}</label>
        <input id="{{ $uid }}-email" type="email" name="email" required maxlength="160" placeholder="{{ __('qalam-newsletter::messages.email_placeholder') }}" autocomplete="email" dir="ltr">
        <button type="submit">{{ __('qalam-newsletter::messages.subscribe') }}</button>
        @if (($captcha ?? '') !== '')
            {!! $captcha !!}
        @endif
        <p class="qn-msg" data-qn-msg role="status" hidden></p>
    </form>
    @if ($tracking ?? false)<p class="qn-privacy">{{ __('qalam-newsletter::messages.tracking_notice') }}</p>@endif
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function () {
            var root = document.getElementById(@json($uid)), form = root && root.querySelector('[data-qn-form]');
            if (!form || !window.fetch) return;
            var msg = form.querySelector('[data-qn-msg]');
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                if (!form.checkValidity()) { form.reportValidity(); return; }
                var button = form.querySelector('button'); button.disabled = true;
                fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (r) { return r.json(); })
                    .then(function (d) { msg.textContent = d.message; msg.hidden = false; msg.style.color = d.ok ? '' : '#b91c1c'; if (d.ok) form.querySelector('input[type=email]').value = ''; })
                    .catch(function () { msg.textContent = @json(__('qalam-newsletter::messages.network')); msg.hidden = false; })
                    .finally(function () { button.disabled = false; });
            });
        })();
    </script>
</div>
