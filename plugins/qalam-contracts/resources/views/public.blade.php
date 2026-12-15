@php($t = fn ($key, $r = []) => __('qalam-contracts::messages.'.$key, $r))
<div class="qk">
    <style>
        .qk{max-width:820px}
        .qk [hidden]{display:none!important}
        .qk-meta{display:flex;gap:.4rem;flex-wrap:wrap;font-size:.85rem;margin:.2rem 0 1rem}
        .qk-tag{padding:.2rem .6rem;border-radius:1rem;background:rgba(127,127,127,.14)}
        .qk-tag.qk-signed{background:#ecfdf3;color:#166534}
        .qk-tag.qk-declined{background:#fef2f2;color:#991b1b}
        .qk-note{padding:.8rem 1rem;border-radius:.6rem;margin:.8rem 0}
        .qk-ok{background:#ecfdf3;color:#166534}
        .qk-err{background:#fef2f2;color:#991b1b}
        .qk-info{background:rgba(127,127,127,.1)}
        .qk-parties{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.8rem;margin:1rem 0}
        .qk-party{padding:.9rem 1rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.8rem}
        .qk-party b{display:block;font-size:.8rem;opacity:.7;font-weight:600;margin-bottom:.2rem}
        .qk-doc{padding:1.3rem 1.4rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.9rem;line-height:1.85;overflow-wrap:anywhere}
        .qk-doc h1,.qk-doc h2,.qk-doc h3{font-size:1.1rem;margin:1.2rem 0 .4rem}
        .qk-doc h1:first-child,.qk-doc h2:first-child,.qk-doc h3:first-child{margin-top:0}
        .qk form{display:grid;gap:.9rem;padding:1.3rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.9rem;margin:1.2rem 0}
        .qk h2{margin:0;font-size:1.15rem}
        .qk label{display:grid;gap:.3rem;font-weight:600}
        .qk label.qk-check{display:flex;gap:.6rem;align-items:flex-start;font-weight:400}
        .qk label.qk-check input{margin-top:.35rem;width:1.1rem;height:1.1rem;flex:none}
        .qk input[type=text],.qk textarea{width:100%;box-sizing:border-box;padding:.65rem .8rem;border:1px solid var(--q-border,rgba(0,0,0,.18));border-radius:.55rem;font:inherit;font-weight:400;background:var(--q-background,#fff);color:var(--q-text,inherit)}
        .qk input:focus-visible,.qk textarea:focus-visible,.qk button:focus-visible,.qk canvas:focus-visible{outline:2px solid var(--q-primary,#0f3d3e);outline-offset:2px}
        .qk small{font-weight:400;opacity:.7}
        .qk button,.qk .qk-btn{justify-self:start;display:inline-block;padding:.7rem 1.4rem;border:0;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:700;cursor:pointer;text-decoration:none}
        .qk button.qk-quiet,.qk .qk-btn.qk-quiet{background:transparent;color:var(--q-primary,#0f3d3e);border:1px solid currentColor}
        .qk-pad{display:grid;gap:.4rem}
        .qk-pad canvas{width:100%;height:170px;border:1px dashed var(--q-border,rgba(0,0,0,.3));border-radius:.6rem;background:#fff;touch-action:none;cursor:crosshair}
        .qk-pad-bar{display:flex;justify-content:space-between;align-items:center;gap:.5rem;font-size:.85rem}
        .qk-pad-bar button{padding:.3rem .8rem;font-weight:600}
        .qk-seal{display:grid;gap:.5rem;padding:1.2rem;border:2px solid #16a34a;border-radius:.9rem;margin:1.2rem 0}
        .qk-seal img{max-width:260px;max-height:110px;background:#fff;border-radius:.4rem}
        .qk-seal dl{display:grid;grid-template-columns:auto 1fr;gap:.3rem .9rem;margin:0;font-size:.9rem}
        .qk-seal dt{opacity:.7}
        .qk-seal dd{margin:0;overflow-wrap:anywhere}
        .qk-hash{font-family:ui-monospace,monospace;font-size:.78rem}
        .qk-decline{border-style:dashed!important}
        .qk-decline summary{cursor:pointer;font-weight:600}
        @media (max-width:480px){.qk-doc{padding:1rem}.qk form{padding:1rem}.qk button,.qk .qk-btn{justify-self:stretch;text-align:center}}
    </style>
    <div class="qk-meta">
        <span class="qk-tag" dir="ltr">{{ $contract->number }}</span>
        <span class="qk-tag qk-{{ $contract->status }}">{{ $t('status_'.$contract->status) }}</span>
        @if ($contract->valid_until && $contract->status === 'sent')<span class="qk-tag">{{ $t('valid_until') }}: {{ qalam_date($contract->valid_until) }}</span>@endif
    </div>
    @if ($notice)<p class="qk-note {{ request('done') === 'closed' ? 'qk-err' : 'qk-ok' }}" role="status">{{ $notice }}</p>@endif
    @if ($contract->status === 'sent' && $contract->isExpired())<p class="qk-note qk-err" role="status">{{ $t('expired') }}</p>@endif

    <div class="qk-parties">
        <div class="qk-party"><b>{{ $t('first_party') }}</b>{{ \QalamContracts\Contracts::siteTitle($contract->locale) }}</div>
        <div class="qk-party"><b>{{ $t('second_party') }}</b>{{ $contract->client_name }}@if ($contract->client_company)<br>{{ $contract->client_company }}@endif</div>
    </div>

    <article class="qk-doc" lang="{{ $contract->locale }}" dir="{{ \App\Support\Locales::dir($contract->locale) }}">{!! $contract->html() !!}</article>

    @if ($contract->status === 'signed')
        <section class="qk-seal" aria-labelledby="qk-seal-title">
            <h2 id="qk-seal-title">{{ $t('signature_record') }}</h2>
            @if ($contract->signature)<img src="{{ $contract->signature }}" alt="{{ $t('drawn_signature') }}">@endif
            <dl>
                <dt>{{ $t('signer') }}</dt><dd>{{ $contract->signer_name }}</dd>
                <dt>{{ $t('signed_at') }}</dt><dd>{{ qalam_date($contract->signed_at, true) }}</dd>
                <dt>{{ $t('ip') }}</dt><dd dir="ltr">{{ $contract->signer_ip }}</dd>
                <dt>SHA-256</dt><dd class="qk-hash" dir="ltr">{{ $contract->signed_hash }}</dd>
                <dt>{{ $t('integrity') }}</dt><dd>{{ $contract->intact() ? $t('intact') : $t('not_intact') }}</dd>
            </dl>
            <a class="qk-btn qk-quiet" href="{{ $contract->pdfLink() }}" rel="nofollow">{{ $t('download_pdf') }}</a>
        </section>
    @elseif ($contract->status === 'declined')
        <p class="qk-note qk-info">{{ $t('declined_on', ['date' => qalam_date($contract->declined_at)]) }}</p>
    @elseif ($contract->canBeSigned())
        @if ($error)<p class="qk-note qk-err" role="alert">{{ $error }}</p>@endif
        <form method="post" action="{{ route('qalam-contracts.sign', $contract->reference) }}" id="sign" data-qk-sign>
            <h2>{{ $t('sign_title') }}</h2>
            <p style="margin:0">{{ $t('sign_intro') }}</p>
            <label>{{ $t('your_name') }}<input type="text" name="name" required minlength="3" maxlength="160" autocomplete="name" value="{{ $contract->client_name }}"></label>
            @if ($drawing)
                <div class="qk-pad">
                    <span style="font-weight:600">{{ $t('draw_signature') }} <small>{{ $t('optional') }}</small></span>
                    <canvas width="760" height="200" tabindex="0" aria-label="{{ $t('draw_signature') }}" data-qk-pad></canvas>
                    <div class="qk-pad-bar"><small>{{ $t('draw_help') }}</small><button type="button" class="qk-quiet" data-qk-clear>{{ $t('clear') }}</button></div>
                    <input type="hidden" name="signature" value="">
                </div>
            @endif
            <label class="qk-check"><input type="checkbox" name="agree" value="1" required><span>{{ $t('agree') }}</span></label>
            <input type="hidden" name="k" value="{{ $key }}">
            <button type="submit">{{ $t('sign_button') }}</button>
            <small>{{ $t('sign_record_note') }}</small>
        </form>
        <details class="qk-decline">
            <summary>{{ $t('decline_title') }}</summary>
            <form method="post" action="{{ route('qalam-contracts.decline', $contract->reference) }}">
                <label>{{ $t('decline_reason') }} <small>{{ $t('optional') }}</small><textarea name="reason" maxlength="1000" rows="3"></textarea></label>
                <input type="hidden" name="k" value="{{ $key }}">
                <button type="submit" class="qk-quiet">{{ $t('decline_button') }}</button>
            </form>
        </details>
        @if ($drawing)
            <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
                (function () {
                    var form = document.querySelector('[data-qk-sign]');
                    var canvas = form && form.querySelector('[data-qk-pad]');
                    if (!canvas) return;
                    var ctx = canvas.getContext('2d'), drawing = false, used = false, last = null;
                    ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111827';
                    function point(e) { var r = canvas.getBoundingClientRect(); return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height }; }
                    canvas.addEventListener('pointerdown', function (e) { drawing = true; last = point(e); canvas.setPointerCapture(e.pointerId); e.preventDefault(); });
                    canvas.addEventListener('pointermove', function (e) { if (!drawing) return; var p = point(e); ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke(); last = p; used = true; e.preventDefault(); });
                    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (n) { canvas.addEventListener(n, function () { drawing = false; }); });
                    form.querySelector('[data-qk-clear]').addEventListener('click', function () { ctx.clearRect(0, 0, canvas.width, canvas.height); used = false; });
                    form.addEventListener('submit', function () { form.querySelector('[name=signature]').value = used ? canvas.toDataURL('image/png') : ''; });
                })();
            </script>
        @endif
    @endif
</div>
