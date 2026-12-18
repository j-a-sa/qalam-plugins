<section class="qalam-comments q-wrap" id="comments" dir="{{ $dir }}">
    <style>
        [hidden]{display:none!important}
        .qalam-comments{margin-block:3rem 1rem;border-top:1px solid rgba(0,0,0,.1);padding-top:2rem}
        .qalam-comments h2{font-size:1.35rem;margin:0 0 1.25rem}
        .qalam-comments ol{list-style:none;margin:0;padding:0}
        .qc-item{display:flex;gap:.85rem;margin:0 0 1.4rem}
        .qc-item .qc-item{margin:1rem 0 0}
        .qc-avatar{flex:0 0 2.6rem;height:2.6rem;border-radius:50%;display:grid;place-items:center;color:#fff;font-weight:700;font-size:.95rem}
        .qc-main{flex:1;min-width:0}
        .qc-meta{display:flex;flex-wrap:wrap;gap:.5rem;align-items:baseline;margin-bottom:.3rem}
        .qc-name{font-weight:700}
        .qc-staff{font-size:.72rem;padding:.1rem .45rem;border-radius:1rem;background:var(--q-primary,#0f3d3e);color:#fff}
        .qc-date{font-size:.82rem;opacity:.65}
        .qc-body{line-height:1.75;overflow-wrap:anywhere}
        .qc-reply-btn{background:none;border:0;padding:0;margin-top:.35rem;color:var(--q-primary,#0f3d3e);font:inherit;font-size:.88rem;cursor:pointer}
        .qc-replies{margin-top:.25rem;padding-inline-start:.25rem;border-inline-start:2px solid rgba(0,0,0,.07)}
        .qc-replies>li{padding-inline-start:1rem}
        .qc-form{display:grid;gap:.8rem;max-width:680px;margin-top:1.5rem}
        .qc-form .qc-row{display:grid;gap:.8rem;grid-template-columns:1fr 1fr}
        @media (max-width:600px){.qc-form .qc-row{grid-template-columns:1fr}}
        .qc-form label{display:block;font-weight:600;margin-bottom:.3rem;font-size:.92rem}
        .qc-form input,.qc-form textarea{width:100%;box-sizing:border-box;padding:.65rem .8rem;border:1px solid rgba(0,0,0,.18);border-radius:.55rem;font:inherit;background:#fff;color:inherit}
        .qc-form textarea{min-height:120px}
        .qc-form button[type=submit]{justify-self:start;padding:.7rem 1.4rem;border:0;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:600;cursor:pointer}
        .qc-form button[disabled]{opacity:.6}
        .qc-hp{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap}
        .qc-note{padding:.8rem 1rem;border-radius:.6rem}
        .qc-ok{background:#ecfdf3;color:#166534}
        .qc-err{background:#fef2f2;color:#991b1b}
        .qc-replying{display:flex;gap:.6rem;align-items:center;font-size:.9rem;background:rgba(0,0,0,.04);padding:.5rem .8rem;border-radius:.5rem}
        .qc-replying button{background:none;border:0;color:#991b1b;cursor:pointer;font:inherit}
        img.qc-avatar{object-fit:cover;background:rgba(0,0,0,.06)}
        .qc-pages{display:flex;flex-wrap:wrap;gap:.4rem;margin:0 0 1.5rem}
        .qc-pages a,.qc-pages span{min-width:2.2rem;padding:.35rem .6rem;border-radius:.45rem;text-align:center;border:1px solid rgba(0,0,0,.15);text-decoration:none;color:inherit}
        .qc-pages span{background:var(--q-primary,#0f3d3e);border-color:transparent;color:#fff}
        .qc-signed{margin:0;font-size:.92rem}
        .qc-privacy{font-size:.8rem;opacity:.65;margin:0}
    </style>

    <h2>{{ $count > 0 ? trans_choice('qalam-comments::messages.count', $count, ['count' => $count]) : __('qalam-comments::messages.title') }}</h2>

    @if ($items !== [])
        <ol>
            @foreach ($items as $item)
                @include('qalam-comments::item', ['item' => $item])
            @endforeach
        </ol>
        @if ($pages > 1)
            <nav class="qc-pages" aria-label="{{ __('qalam-comments::messages.pages') }}">
                @foreach (range(1, $pages) as $n)
                    @if ($n === $page)<span aria-current="page">{{ $n }}</span>@else<a href="{{ $pageUrl($n) }}">{{ $n }}</a>@endif
                @endforeach
            </nav>
        @endif
    @elseif ($open)
        <p>{{ __('qalam-comments::messages.be_first') }}</p>
    @endif

    @if ($open && $membersOnly && ! $user)
        <p class="qc-note" style="background:rgba(0,0,0,.04)">{{ __('qalam-comments::messages.members_only') }}
            <a href="{{ $loginUrl }}">{{ __('qalam-comments::messages.sign_in') }}</a>@if ($signUpUrl) · <a href="{{ $signUpUrl }}">{{ __('qalam-comments::messages.sign_up') }}</a>@endif
        </p>
    @elseif ($open)
        <form class="qc-form" method="post" action="{{ $action }}" novalidate data-qc-form>
            <h3 style="margin:0;font-size:1.1rem">{{ __('qalam-comments::messages.leave') }}</h3>
            <div class="qc-note qc-ok" data-qc-ok hidden role="status"></div>
            <div class="qc-note qc-err" data-qc-err hidden role="alert"></div>
            <div class="qc-replying" data-qc-replying hidden>
                <span data-qc-replying-text></span>
                <button type="button" data-qc-cancel>{{ __('qalam-comments::messages.cancel') }}</button>
            </div>
            <input type="hidden" name="parent_id" value="" data-qc-parent>
            <input type="hidden" name="_t" value="{{ $token }}">
            @if ($user)<input type="hidden" name="_token" value="{{ csrf_token() }}">@endif
            <div class="qc-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
            @if ($user)
                <p class="qc-signed">{{ __('qalam-comments::messages.signed_in_as', ['name' => $user['name']]) }}</p>
            @else
            <div class="qc-row">
                <div>
                    <label for="qc-name">{{ __('qalam-comments::messages.name') }}</label>
                    <input id="qc-name" name="name" dir="auto" required minlength="2" maxlength="80" autocomplete="name">
                </div>
                <div>
                    <label for="qc-email">{{ __('qalam-comments::messages.email') }}@unless ($requireEmail) <small style="font-weight:400;opacity:.7">({{ __('qalam-comments::messages.optional') }})</small>@endunless</label>
                    <input id="qc-email" name="email" type="email" @required($requireEmail) maxlength="160" autocomplete="email" dir="ltr">
                </div>
            </div>
            @endif
            <div>
                <label for="qc-body">{{ __('qalam-comments::messages.comment') }}</label>
                <textarea id="qc-body" name="body" dir="auto" required minlength="2" maxlength="5000"></textarea>
            </div>
            @if (($captcha ?? '') !== '')
                {!! $captcha !!}
            @endif
            <p class="qc-privacy">{{ __('qalam-comments::messages.privacy') }}@if ($privacyUrl) <a href="{{ $privacyUrl }}" rel="privacy-policy">{{ __('settings.privacy.link') }}</a>@endif</p>
            <button type="submit">{{ __('qalam-comments::messages.submit') }}</button>
        </form>
        <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
            (function () {
                var form = document.querySelector('[data-qc-form]');
                if (!form || !window.fetch) return;
                var ok = form.querySelector('[data-qc-ok]'), err = form.querySelector('[data-qc-err]');
                var parent = form.querySelector('[data-qc-parent]'), replying = form.querySelector('[data-qc-replying]');
                var replyingText = form.querySelector('[data-qc-replying-text]'), label = @json(__('qalam-comments::messages.replying_to', ['name' => '%s']));
                document.querySelectorAll('[data-qc-reply]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        parent.value = btn.getAttribute('data-qc-reply');
                        replyingText.textContent = label.replace('%s', btn.getAttribute('data-qc-name'));
                        replying.hidden = false;
                        form.scrollIntoView({behavior: 'smooth', block: 'start'});
                        (form.querySelector('#qc-name') || form.querySelector('#qc-body')).focus({preventScroll: true});
                    });
                });
                form.querySelector('[data-qc-cancel]').addEventListener('click', function () { parent.value = ''; replying.hidden = true; });
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    if (!form.checkValidity()) { form.reportValidity(); return; }
                    var button = form.querySelector('button[type=submit]');
                    button.disabled = true; ok.hidden = true; err.hidden = true;
                    fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data.ok) {
                                ok.textContent = data.message; ok.hidden = false;
                                form.querySelector('#qc-body').value = '';
                                parent.value = ''; replying.hidden = true;
                                if (data.comment) { setTimeout(function () { location.hash = 'comment-' + data.comment.id; location.reload(); }, 900); }
                            } else { err.textContent = data.message; err.hidden = false; }
                        })
                        .catch(function () { err.textContent = @json(__('qalam-comments::messages.network')); err.hidden = false; })
                        .finally(function () { button.disabled = false; if (window.turnstile) { try { turnstile.reset(); } catch (x) {} } });
                });
            })();
        </script>
    @else
        <p class="qc-note" style="background:rgba(0,0,0,.04)">{{ __('qalam-comments::messages.closed') }}</p>
    @endif
</section>
