<div class="qj-job">
    <style>
        .qj-job{max-width:760px}
        .qj-job [hidden]{display:none!important}
        .qj-back{font-size:.9rem;text-decoration:none}
        .qj-job h1{margin:.6rem 0 .5rem}
        .qj-meta{display:flex;gap:.4rem;flex-wrap:wrap;font-size:.85rem;margin-bottom:1rem}
        .qj-tag{padding:.2rem .6rem;border-radius:1rem;background:rgba(127,127,127,.14)}
        .qj-body{line-height:1.9}
        .qj-form{display:grid;gap:.9rem;margin-top:1.5rem;padding:1.3rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.9rem}
        .qj-form h2{margin:0;font-size:1.2rem}
        .qj-form label{display:grid;gap:.3rem;font-weight:600}
        .qj-form input:not([type=checkbox]),.qj-form textarea{width:100%;box-sizing:border-box;padding:.65rem .8rem;border:1px solid var(--q-border,rgba(0,0,0,.18));border-radius:.55rem;font:inherit;font-weight:400;background:var(--q-background,#fff);color:var(--q-text,inherit)}
        .qj-form input:focus-visible,.qj-form textarea:focus-visible,.qj-form button:focus-visible{outline:2px solid var(--q-primary,#0f3d3e);outline-offset:2px}
        .qj-form textarea{min-height:140px}
        .qj-form small{font-weight:400;opacity:.7}
        .qj-form button{justify-self:start;padding:.7rem 1.4rem;border:0;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:700;cursor:pointer}
        .qj-form button[disabled]{opacity:.6}
        .qj-note{padding:.8rem 1rem;border-radius:.6rem}
        .qj-ok{background:#ecfdf3;color:#166534}
        .qj-err{background:#fef2f2;color:#991b1b}
        .qj-req{color:#b91c1c}
        .qj-hp{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap}
    </style>
    @if ($schema)<script type="application/ld+json">{!! $schema !!}</script>@endif
    <a class="qj-back" href="{{ $back }}">{{ qalam_dir() === 'rtl' ? '→' : '←' }} {{ __('qalam-jobs::messages.all_jobs') }}</a>
    <h1>{{ $job['title'] }}</h1>
    <div class="qj-meta">
        @foreach (array_filter([$job['department'], $job['location'], $job['type'], $job['workplace'], $job['salary']]) as $tag)<span class="qj-tag">{{ $tag }}</span>@endforeach
        @if ($job['closes'])<span class="qj-tag">{{ __('qalam-jobs::messages.closes', ['date' => $job['closes']]) }}</span>@endif
    </div>
    @if ($job['summary'] !== '')<p><strong>{{ $job['summary'] }}</strong></p>@endif
    <div class="qj-body">{!! $job['description'] !!}</div>
    <div id="apply">
        @if ($applied)
            <p class="qj-note qj-ok" role="status">{{ __('qalam-jobs::messages.applied') }}</p>
        @elseif (! $job['open'])
            <p class="qj-note qj-err">{{ __('qalam-jobs::messages.closed') }}</p>
        @else
            <form class="qj-form" method="post" action="{{ $action }}" enctype="multipart/form-data" data-qj-form>
                <h2>{{ __('qalam-jobs::messages.apply_title') }}</h2>
                <label>{{ __('qalam-jobs::messages.name') }} <span class="qj-req" aria-hidden="true">*</span><input type="text" name="name" required maxlength="150" autocomplete="name"></label>
                <label>{{ __('qalam-jobs::messages.email') }} <span class="qj-req" aria-hidden="true">*</span><input type="email" name="email" required maxlength="190" autocomplete="email" dir="ltr"></label>
                <label>{{ __('qalam-jobs::messages.phone') }}<input type="tel" name="phone" maxlength="30" autocomplete="tel" dir="ltr"></label>
                <label>{{ __('qalam-jobs::messages.link') }} <small>{{ __('qalam-jobs::messages.link_help') }}</small><input type="url" name="link" maxlength="300" dir="ltr" placeholder="https://"></label>
                <label>{{ __('qalam-jobs::messages.cv') }} <span class="qj-req" aria-hidden="true">*</span> <small>{{ __('qalam-jobs::messages.cv_help', ['size' => (int) (\QalamJobs\Http\JobController::CV_MAX_KB / 1024)]) }}</small><input type="file" name="cv" required accept=".pdf,.doc,.docx"></label>
                <label>{{ __('qalam-jobs::messages.cover') }}<textarea name="cover" maxlength="5000"></textarea></label>
                <div class="qj-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
                <input type="hidden" name="_t" value="{{ $token }}">
                <input type="hidden" name="_locale" value="{{ $locale }}">
                {!! $captcha !!}
                <p class="qj-note qj-err" data-qj-err role="alert" hidden></p>
                <button type="submit">{{ __('qalam-jobs::messages.send') }}</button>
                <small>{{ __('qalam-jobs::messages.privacy') }}</small>
            </form>
            <p class="qj-note qj-ok" data-qj-ok role="status" hidden></p>
            <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
                (function () {
                    var form = document.querySelector('[data-qj-form]');
                    if (!form || !window.fetch || !window.FormData) return;
                    var err = form.querySelector('[data-qj-err]'), ok = document.querySelector('[data-qj-ok]'), btn = form.querySelector('button[type=submit]');
                    var failed = {!! json_encode(__('qalam-jobs::messages.failed'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};
                    form.addEventListener('submit', function (e) {
                        e.preventDefault();
                        err.hidden = true; btn.disabled = true;
                        fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
                            .then(function (r) { return r.json(); })
                            .then(function (j) {
                                if (j.ok) { form.hidden = true; ok.textContent = j.message; ok.hidden = false; ok.focus && ok.scrollIntoView({block: 'center'}); return; }
                                btn.disabled = false; err.textContent = j.message || failed; err.hidden = false;
                            })
                            .catch(function () { btn.disabled = false; err.textContent = failed; err.hidden = false; });
                    });
                })();
            </script>
        @endif
    </div>
</div>
