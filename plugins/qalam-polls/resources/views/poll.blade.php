<div class="qalam-poll" id="qalam-poll-{{ $poll->slug }}" dir="{{ $dir }}" data-qp="{{ $poll->id }}" data-qp-kind="{{ $poll->kind }}" data-qp-limit="{{ $poll->limit }}" data-qp-now="{{ $resultsNow ? 1 : 0 }}" data-qp-after="{{ $resultsAfter ? 1 : 0 }}" data-qp-results-url="{{ $resultsUrl }}">
    <style>
        .qalam-poll{max-width:640px;margin:1.5rem 0;padding:1.2rem 1.3rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.9rem;background:var(--q-surface,transparent)}
        .qalam-poll [hidden]{display:none!important}
        .qalam-poll .qp-title{margin:0 0 .4rem;font-size:1.2rem}
        .qalam-poll .qp-intro{margin:0 0 1rem;opacity:.85}
        .qalam-poll form{display:grid;gap:1.1rem}
        .qalam-poll fieldset{border:0;margin:0;padding:0;min-width:0}
        .qalam-poll legend{font-weight:700;margin-bottom:.5rem;padding:0}
        .qalam-poll .qp-req{color:#b91c1c;margin-inline-start:.2em}
        .qalam-poll .qp-choice{display:flex;gap:.55rem;align-items:center;padding:.5rem .7rem;margin-bottom:.4rem;border:1px solid var(--q-border,rgba(0,0,0,.14));border-radius:.6rem;cursor:pointer}
        .qalam-poll .qp-choice:hover{border-color:var(--q-primary,#0f3d3e)}
        .qalam-poll .qp-choice.qp-right{border-color:#15803d;background:#ecfdf3}
        .qalam-poll .qp-choice.qp-wrong{border-color:#b91c1c;background:#fef2f2}
        .qalam-poll .qp-stars{display:flex;gap:.4rem;flex-wrap:wrap}
        .qalam-poll .qp-stars label{display:flex;gap:.3rem;align-items:center;padding:.4rem .7rem;border:1px solid var(--q-border,rgba(0,0,0,.14));border-radius:.6rem;cursor:pointer}
        .qalam-poll textarea{width:100%;box-sizing:border-box;min-height:110px;padding:.65rem .8rem;border:1px solid var(--q-border,rgba(0,0,0,.18));border-radius:.55rem;font:inherit;background:var(--q-background,#fff);color:var(--q-text,inherit)}
        .qalam-poll input:focus-visible,.qalam-poll textarea:focus-visible,.qalam-poll button:focus-visible{outline:2px solid var(--q-primary,#0f3d3e);outline-offset:2px}
        .qalam-poll .qp-actions{display:flex;gap:.6rem;flex-wrap:wrap;align-items:center}
        .qalam-poll button{padding:.65rem 1.3rem;border:0;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:600;cursor:pointer}
        .qalam-poll button.qp-link{background:transparent;color:var(--q-primary,#0f3d3e);border:1px solid currentColor}
        .qalam-poll button[disabled]{opacity:.6}
        .qalam-poll .qp-note{padding:.75rem 1rem;border-radius:.6rem;margin-top:1rem}
        .qalam-poll .qp-ok{background:#ecfdf3;color:#166534}
        .qalam-poll .qp-warn{background:#fffbeb;color:#92400e}
        .qalam-poll .qp-err{background:#fef2f2;color:#991b1b}
        .qalam-poll .qp-results{display:grid;gap:1rem;margin-top:1rem}
        .qalam-poll .qp-r-label{font-weight:700;margin-bottom:.4rem}
        .qalam-poll .qp-bar{margin-bottom:.5rem}
        .qalam-poll .qp-bar-head{display:flex;justify-content:space-between;gap:1rem;font-size:.92rem}
        .qalam-poll .qp-track{height:.55rem;border-radius:1rem;background:rgba(127,127,127,.18);overflow:hidden;margin-top:.25rem}
        .qalam-poll .qp-fill{height:100%;border-radius:1rem;background:var(--q-primary,#0f3d3e)}
        .qalam-poll .qp-meta{font-size:.85rem;opacity:.7}
        .qalam-poll .qp-hp{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap}
    </style>
    <h3 class="qp-title">{{ $poll->title }}</h3>
    @if (trim((string) $poll->intro) !== '')<p class="qp-intro">{{ $poll->intro }}</p>@endif
    @if ($open)
        <form method="post" action="{{ $action }}" data-qp-form novalidate>
            @foreach ($questions as $question)
                <fieldset data-qp-q="{{ $question['id'] }}">
                    <legend>{{ $question['label'] }}@if ($question['required'])<span class="qp-req" aria-hidden="true">*</span>@endif</legend>
                    @if ($question['type'] === 'single' || $question['type'] === 'multiple')
                        @foreach ($question['options'] as $option)
                            <label class="qp-choice" data-qp-o="{{ $option['id'] }}"><input type="{{ $question['type'] === 'single' ? 'radio' : 'checkbox' }}" name="a[{{ $question['id'] }}]{{ $question['type'] === 'multiple' ? '[]' : '' }}" value="{{ $option['id'] }}" @if ($question['type'] === 'single' && $question['required'] && $loop->first) required @endif> <span>{{ $option['label'] }}</span></label>
                        @endforeach
                    @elseif ($question['type'] === 'rating')
                        <div class="qp-stars">
                            @for ($i = 1; $i <= 5; $i++)
                                <label><input type="radio" name="a[{{ $question['id'] }}]" value="{{ $i }}" @if ($question['required'] && $i === 1) required @endif> <span aria-hidden="true">{{ str_repeat('★', $i) }}</span><span class="qp-hp">{{ trans_choice('qalam-polls::messages.stars', $i, ['count' => $i]) }}</span></label>
                            @endfor
                        </div>
                    @else
                        <textarea name="a[{{ $question['id'] }}]" maxlength="{{ \QalamPolls\Models\Poll::TEXT_MAX }}" aria-label="{{ $question['label'] }}" @if ($question['required']) required @endif></textarea>
                    @endif
                </fieldset>
            @endforeach
            <div class="qp-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
            <input type="hidden" name="_t" value="{{ $token }}">
            <input type="hidden" name="_page" value="">
            <input type="hidden" name="_locale" value="{{ $locale }}">
            <div class="qp-actions">
                <button type="submit">{{ __('qalam-polls::messages.submit_'.$poll->kind) }}</button>
                @if ($resultsNow)<button type="button" class="qp-link" data-qp-show>{{ __('qalam-polls::messages.view_results') }}</button>@endif
            </div>
        </form>
    @else
        <p class="qp-note qp-err">{{ __('qalam-polls::messages.closed') }}</p>
    @endif
    <div class="qp-note" data-qp-msg role="status" aria-live="polite" hidden></div>
    <div class="qp-results" data-qp-results hidden></div>
    @php($strings = collect(['votes' => 'votes_js', 'people' => 'people_js', 'average' => 'average_js', 'score' => 'score_js', 'already' => 'already', 'failed' => 'failed'])->map(fn ($key) => __('qalam-polls::messages.'.$key))->all())
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function () {
            var box = document.getElementById(@json('qalam-poll-'.$poll->slug));
            if (!box || box.dataset.qpReady) return;
            box.dataset.qpReady = '1';
            var t = {!! json_encode($strings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};
            var form = box.querySelector('[data-qp-form]'), msg = box.querySelector('[data-qp-msg]'), out = box.querySelector('[data-qp-results]');
            var key = 'qalam-poll-' + box.dataset.qp, limited = box.dataset.qpLimit !== 'none';
            function stored() { try { return limited && localStorage.getItem(key) === '1'; } catch (e) { return false; } }
            function remember() { try { if (limited) localStorage.setItem(key, '1'); } catch (e) {} }
            function say(text, ok) { msg.textContent = text; msg.className = 'qp-note ' + (ok === 'warn' ? 'qp-warn' : ok ? 'qp-ok' : 'qp-err'); msg.hidden = false; }
            function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }
            function draw(r) {
                out.textContent = '';
                r.questions.forEach(function (q) {
                    var wrap = el('div');
                    wrap.appendChild(el('div', 'qp-r-label', q.label));
                    if (q.options) {
                        q.options.forEach(function (o) {
                            var bar = el('div', 'qp-bar'), head = el('div', 'qp-bar-head'), track = el('div', 'qp-track'), fill = el('div', 'qp-fill');
                            head.appendChild(el('span', '', o.label));
                            head.appendChild(el('span', 'qp-meta', o.percent + '% · ' + t.votes.replace(':count', o.votes)));
                            fill.style.width = o.percent + '%';
                            track.appendChild(fill); bar.appendChild(head); bar.appendChild(track); wrap.appendChild(bar);
                        });
                    } else if (q.type === 'rating') {
                        wrap.appendChild(el('div', 'qp-meta', q.average === null ? '—' : t.average.replace(':average', q.average)));
                    }
                    out.appendChild(wrap);
                });
                out.appendChild(el('div', 'qp-meta', t.people.replace(':count', r.people)));
                out.hidden = false;
            }
            function load() {
                fetch(box.dataset.qpResultsUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (res) { return res.ok ? res.json() : null; })
                    .then(function (j) { if (j && j.ok) draw(j.results); })
                    .catch(function () {});
            }
            function mark(quiz) {
                Object.keys(quiz.questions).forEach(function (id) {
                    var q = quiz.questions[id], set = box.querySelector('[data-qp-q="' + id + '"]');
                    if (!set) return;
                    Array.prototype.forEach.call(set.querySelectorAll('[data-qp-o]'), function (label) {
                        var input = label.querySelector('input'), right = q.correct.indexOf(label.dataset.qpO) !== -1;
                        if (right) label.classList.add('qp-right'); else if (input.checked) label.classList.add('qp-wrong');
                    });
                });
            }
            function done(j) {
                remember();
                if (form) {
                    Array.prototype.forEach.call(form.querySelectorAll('input,textarea,button'), function (n) { n.disabled = true; });
                    if (!j.quiz) form.hidden = true;
                }
                if (j.quiz) { mark(j.quiz); say(t.score.replace(':score', j.quiz.score).replace(':total', j.quiz.total) + ' ' + j.message, j.quiz.score === j.quiz.total ? true : 'warn'); } else { say(j.message, true); }
                if (j.results) draw(j.results);
            }
            if (form && stored()) {
                form.hidden = true;
                say(t.already, true);
                if (box.dataset.qpAfter === '1') load();
            } else if (!form && box.dataset.qpNow === '1') {
                load();
            }
            var show = box.querySelector('[data-qp-show]');
            if (show) show.addEventListener('click', function () { show.hidden = true; load(); });
            if (!form) return;
            form.querySelector('[name=_page]').value = location.href.split('#')[0];
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var groups = form.querySelectorAll('fieldset');
                for (var i = 0; i < groups.length; i++) {
                    var need = groups[i].querySelector('[required]');
                    if (need && !need.checkValidity()) { need.reportValidity(); return; }
                }
                var btn = form.querySelector('button[type=submit]');
                btn.disabled = true; msg.hidden = true;
                fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (r) { return r.json().then(function (j) { return {status: r.status, body: j}; }); })
                    .then(function (res) {
                        if (res.body.ok) { done(res.body); return; }
                        btn.disabled = false;
                        if (res.status === 409) { remember(); form.hidden = true; if (res.body.results) draw(res.body.results); }
                        say(res.body.message || t.failed, false);
                    })
                    .catch(function () { btn.disabled = false; say(t.failed, false); });
            });
        })();
    </script>
</div>
