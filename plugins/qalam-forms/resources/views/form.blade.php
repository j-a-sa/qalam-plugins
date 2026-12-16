<div class="qalam-form" id="qalam-form-{{ $form->slug }}" dir="{{ $dir }}">
    <style>
        [hidden]{display:none!important}
        .qalam-form{max-width:640px;margin:1.5rem 0}
        .qalam-form form{display:grid;gap:.9rem;grid-template-columns:minmax(0,1fr)}
        .qalam-form form>*{grid-column:1/-1;min-width:0}
        @media (min-width:640px){.qalam-form form{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:1rem}.qalam-form form>.qf-half{grid-column:auto}}
        .qalam-form label,.qalam-form legend{display:block;font-weight:600;margin-bottom:.3rem;padding:0}
        .qalam-form fieldset{border:0;margin:0;padding:0;min-width:0}
        .qalam-form input:not([type=checkbox]):not([type=radio]),.qalam-form select,.qalam-form textarea{width:100%;box-sizing:border-box;padding:.65rem .8rem;border:1px solid var(--q-border,rgba(0,0,0,.18));border-radius:.55rem;font:inherit;background:var(--q-background,#fff);color:var(--q-text,inherit);text-align:start}
        .qalam-form input:focus-visible,.qalam-form select:focus-visible,.qalam-form textarea:focus-visible{outline:2px solid var(--q-primary,#0f3d3e);outline-offset:1px;border-color:var(--q-primary,#0f3d3e)}
        .qalam-form textarea{min-height:130px}
        .qalam-form .qf-choice{display:flex;gap:.45rem;align-items:center;font-weight:400}
        .qalam-form .qf-required{color:#b91c1c;margin-inline-start:.2em}
        .qalam-form .qf-hp{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap}
        .qalam-form .qf-sr{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap}
        .qalam-form button{justify-self:start;padding:.7rem 1.4rem;border:0;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:600;cursor:pointer}
        .qalam-form button:hover{opacity:.92}
        .qalam-form button:focus-visible{outline:3px solid var(--q-accent,var(--q-primary,#0f3d3e));outline-offset:2px}
        .qalam-form button[disabled]{opacity:.6}
        .qalam-form .qf-note{padding:.8rem 1rem;border-radius:.6rem}
        .qalam-form .qf-ok{background:#ecfdf3;color:#166534}
        .qalam-form .qf-err{background:#fef2f2;color:#991b1b}
        .qalam-form .qf-help{font-size:.85rem;opacity:.7;margin-top:.25rem}
        .qalam-form .qf-step{display:contents}
        .qalam-form .qf-step-title{font-size:1.1rem;margin:0}
        .qalam-form .qf-progress{font-size:.85rem;opacity:.75}
        .qalam-form .qf-nav{display:flex;gap:.6rem;flex-wrap:wrap}
        .qalam-form .qf-nav button{justify-self:auto}
        .qalam-form .qf-nav .qf-prev{background:transparent;color:var(--q-primary,#0f3d3e);border:1px solid currentColor}
        .qalam-form .qf-calc{display:block;font-size:1.25rem;font-weight:700;padding:.4rem 0}
        .qalam-form .qf-item{display:flex;justify-content:space-between;align-items:center;gap:.8rem;font-weight:400;margin:.35rem 0}
        .qalam-form .qf-item input[type=number]{width:6rem;flex:none}
        .qalam-form .qf-price{opacity:.75;margin-inline-start:.4em;white-space:nowrap}
        .qalam-form .qf-presets{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem}
        .qalam-form .qf-preset{display:flex;gap:.4rem;align-items:center;font-weight:400;padding:.5rem .8rem;border:1px solid var(--q-border,rgba(0,0,0,.18));border-radius:.55rem;cursor:pointer;margin:0}
        .qalam-form .qf-pay-total{font-weight:700;margin:0}
    </style>

    @if ($sent)
        <div class="qf-note qf-ok" role="status">{{ $success }}</div>
    @endif

    <form method="post" action="{{ $action }}" novalidate data-qalam-form-ajax enctype="multipart/form-data">
        <div class="qf-note qf-ok" data-qf-ok hidden role="status">{{ $success }}</div>
        <div class="qf-note qf-err" data-qf-err hidden role="alert"></div>

        {{-- Texts are in the visitor's language; option values stay the default-language options. --}}
        @php
            $steps = [['title' => '', 'fields' => []]];
            foreach ($fields as $field) {
                if ($field['type'] === 'step') {
                    if ($steps[array_key_last($steps)]['fields'] === [] && count($steps) === 1) {
                        $steps[0]['title'] = $field['label'];
                    } else {
                        $steps[] = ['title' => $field['label'], 'fields' => []];
                    }
                    continue;
                }
                $steps[array_key_last($steps)]['fields'][] = $field;
            }
            $multiStep = count($steps) > 1;
        @endphp
        @if ($multiStep)
            <p class="qf-progress" data-qf-progress aria-live="polite">{{ __('qalam-forms::messages.step_of', ['step' => 1, 'total' => count($steps)]) }}</p>
        @endif
        @foreach ($steps as $stepIndex => $step)
        <div class="qf-step" data-qf-step="{{ $stepIndex }}"{{ $multiStep && $stepIndex > 0 ? ' hidden' : '' }}>
        @if ($multiStep && $step['title'] !== '')<h3 class="qf-step-title">{{ $step['title'] }}</h3>@endif
        @foreach ($step['fields'] as $field)
            @php
                $name = $field['name'];
                $id = 'qf-'.$form->slug.'-'.$name;
                $required = ! empty($field['required']);
                $mark = $required ? '<span class="qf-required" aria-hidden="true">*</span><span class="qf-sr"> ('.e(__('qalam-forms::messages.required_mark')).')</span>' : '';
            @endphp
            <div class="qf-field qf-{{ \QalamForms\Models\Form::width($field) }}"{!! \QalamForms\Conditions::attributes($field) !!}>
                @if ($field['type'] === 'calculation')
                    <span class="qf-label" id="{{ $id }}-label" style="display:block;font-weight:600">{{ $field['label'] }}</span>
                    <output class="qf-calc" id="{{ $id }}" aria-labelledby="{{ $id }}-label" data-qf-calc="{{ $field['formula'] ?? '' }}" data-qf-decimals="{{ (int) ($field['decimals'] ?? 2) }}" dir="ltr">0</output>
                @elseif ($field['type'] === 'checkbox')
                    <label class="qf-choice"><input type="checkbox" name="{{ $name }}" value="1" @required($required)> <span>{{ $field['label'] }}{!! $mark !!}</span></label>
                @elseif ($field['type'] === 'items')
                    <fieldset data-qf-money="{{ $name }}" @if ($required) aria-required="true" @endif>
                        <legend>{{ $field['label'] }}{!! $mark !!}</legend>
                        @foreach (\QalamForms\Payments\Payments::items($field) as $index => $item)
                            @if (! empty($field['quantity']))
                                <label class="qf-item"><span>{{ $item['name'] }}<span class="qf-price" dir="ltr">{{ \QalamForms\Payments\Payments::format($item['price']) }}</span></span><input type="number" name="{{ $name }}[{{ $index }}]" value="0" min="0" max="{{ \QalamForms\Payments\Payments::MAX_QUANTITY }}" step="1" inputmode="numeric" dir="ltr" data-qf-price="{{ $item['price'] }}" aria-label="{{ __('qalam-forms::messages.quantity_of', ['item' => $item['name']]) }}"></label>
                            @else
                                <label class="qf-choice"><input type="checkbox" name="{{ $name }}[{{ $index }}]" value="1" data-qf-price="{{ $item['price'] }}"> {{ $item['name'] }}<span class="qf-price" dir="ltr">{{ \QalamForms\Payments\Payments::format($item['price']) }}</span></label>
                            @endif
                        @endforeach
                    </fieldset>
                @elseif ($field['type'] === 'amount')
                    <fieldset data-qf-money="{{ $name }}" @if ($required) aria-required="true" @endif>
                        <legend>{{ $field['label'] }}{!! $mark !!}</legend>
                        <div class="qf-presets">
                            @foreach (\QalamForms\Payments\Payments::presets($field) as $preset)
                                <label class="qf-preset"><input type="radio" name="{{ $name }}" value="{{ \QalamForms\Payments\Payments::decimal($preset) }}" @required($required)> <span dir="ltr">{{ \QalamForms\Payments\Payments::format($preset) }}</span></label>
                            @endforeach
                            @if (! empty($field['custom']))
                                <label class="qf-preset"><input type="radio" name="{{ $name }}" value="other" @required($required)> <span>{{ __('qalam-forms::messages.amount_other') }}</span></label>
                            @endif
                        </div>
                        @if (! empty($field['custom']))
                            @php([$min, $max] = \QalamForms\Payments\Payments::range($field))
                            <input type="number" name="{{ $name }}_other" min="{{ \QalamForms\Payments\Payments::decimal($min) }}" max="{{ \QalamForms\Payments\Payments::decimal($max) }}" step="0.01" inputmode="decimal" dir="ltr" data-qf-other placeholder="{{ __('qalam-forms::messages.amount_other_placeholder') }}" aria-label="{{ __('qalam-forms::messages.amount_other') }}">
                        @endif
                    </fieldset>
                @elseif ($field['type'] === 'radio')
                    <fieldset @if ($required) aria-required="true" @endif>
                        <legend>{{ $field['label'] }}{!! $mark !!}</legend>
                        @foreach ($field['choices'] as $choice)
                            <label class="qf-choice"><input type="radio" name="{{ $name }}" value="{{ $choice['value'] }}" @required($required)> {{ $choice['label'] }}</label>
                        @endforeach
                    </fieldset>
                @else
                    <label for="{{ $id }}">{{ $field['label'] }}{!! $mark !!}</label>
                    @if ($field['type'] === 'textarea')
                        <textarea id="{{ $id }}" name="{{ $name }}" dir="auto" maxlength="5000" placeholder="{{ $field['placeholder'] ?? '' }}" @required($required)></textarea>
                    @elseif ($field['type'] === 'select')
                        <select id="{{ $id }}" name="{{ $name }}" @required($required)>
                            <option value="">—</option>
                            @foreach ($field['choices'] as $choice)
                                <option value="{{ $choice['value'] }}">{{ $choice['label'] }}</option>
                            @endforeach
                        </select>
                    @elseif ($field['type'] === 'file')
                        <input id="{{ $id }}" type="file" name="{{ $name }}" accept="{{ '.'.implode(',.', array_keys(\QalamForms\Models\Form::FILE_TYPES)) }}" @required($required)>
                    @else
                        <input id="{{ $id }}" type="{{ $field['type'] }}" name="{{ $name }}" maxlength="500" placeholder="{{ $field['placeholder'] ?? '' }}" @required($required) @if ($field['type'] === 'email' || $field['type'] === 'tel') dir="ltr" @else dir="auto" @endif>
                    @endif
                @endif
                @if (! empty($field['help']))<div class="qf-help">{{ $field['help'] }}</div>@endif
            </div>
        @endforeach
        </div>
        @endforeach

        <div class="qf-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
        <input type="hidden" name="_t" value="{{ $token }}">
        <input type="hidden" name="_page" value="">
        <input type="hidden" name="_locale" value="{{ $locale }}">

        @if (($captcha ?? '') !== '')
            {!! $captcha !!}
        @endif

        @if ($pay)
            <p class="qf-pay-total">{{ __('qalam-forms::messages.amount_to_pay') }}: <span dir="ltr">@if ($pay['field'] !== '')<output data-qf-pay="{{ $pay['field'] }}">0.00</output> {{ $pay['symbol'] }}@else{{ $pay['fixed'] }}@endif</span></p>
        @endif

        @if ($multiStep)
            <div class="qf-nav">
                <button type="button" class="qf-prev" data-qf-prev hidden>{{ __('qalam-forms::messages.previous') }}</button>
                <button type="button" data-qf-next>{{ __('qalam-forms::messages.next') }}</button>
                <button type="submit" data-qf-submit hidden>{{ $submit }}</button>
            </div>
        @else
            <button type="submit">{{ $submit }}</button>
        @endif
    </form>

    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function () {
            var root = document.getElementById(@json('qalam-form-'.$form->slug));
            if (!root || root.dataset.bound) return;
            root.dataset.bound = '1';
            var form = root.querySelector('form');
            form.querySelector('[name=_page]').value = location.href.split('#')[0];
            var rules = form.querySelectorAll('[data-qf-if]');
            function answer(name) {
                var els = form.querySelectorAll('[name="' + name.replace(/"/g, '') + '"]'), v = '';
                Array.prototype.forEach.call(els, function (el) {
                    if (el.disabled) return;
                    if (el.type === 'radio') { if (el.checked) v = el.value; } else if (el.type === 'checkbox') { v = el.checked ? '1' : ''; } else { v = el.value; }
                });
                return String(v).trim().toLowerCase();
            }
            function apply() {
                for (var pass = 0; pass < 5; pass++) {
                    Array.prototype.forEach.call(rules, function (box) {
                        var v = answer(box.getAttribute('data-qf-if')), want = String(box.getAttribute('data-qf-val')).trim().toLowerCase(), op = box.getAttribute('data-qf-op');
                        var show = op === 'filled' ? v !== '' : op === 'empty' ? v === '' : op === 'not_equals' ? v !== want : v === want;
                        box.hidden = !show;
                        Array.prototype.forEach.call(box.querySelectorAll('input,select,textarea'), function (el) { el.disabled = !show; });
                    });
                }
            }
            if (rules.length) { form.addEventListener('input', apply); form.addEventListener('change', apply); apply(); }
            var calcs = form.querySelectorAll('[data-qf-calc],[data-qf-pay]');
            function money(box) {
                var total = 0;
                Array.prototype.forEach.call(box.querySelectorAll('input'), function (el) {
                    if (el.disabled) return;
                    if (el.hasAttribute('data-qf-price')) { var q = el.type === 'checkbox' ? (el.checked ? 1 : 0) : (parseInt(el.value, 10) || 0); total += q * parseInt(el.getAttribute('data-qf-price'), 10) / 100; }
                    else if (el.type === 'radio' && el.checked) { var o = box.querySelector('[data-qf-other]'); total = parseFloat(el.value === 'other' ? (o ? o.value : '') : el.value) || 0; }
                });
                return total;
            }
            function num(name) {
                var box = form.querySelector('[data-qf-money="' + name.replace(/"/g, '') + '"]');
                if (box) return money(box);
                var els = form.querySelectorAll('[name="' + name.replace(/"/g, '') + '"]'), v = '';
                if (!els.length) { var out = form.querySelector('output[id$="-' + name.replace(/"/g, '') + '"]'); return out ? parseFloat(out.value || out.textContent) || 0 : 0; }
                Array.prototype.forEach.call(els, function (el) {
                    if (el.disabled) return;
                    if (el.type === 'radio') { if (el.checked) v = el.value; } else if (el.type === 'checkbox') { v = el.checked ? '1' : '0'; } else { v = el.value; }
                });
                v = String(v).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace('٫', '.').replace(/,/g, '').trim();
                return /^-?\d+(\.\d+)?$/.test(v) ? parseFloat(v) : 0;
            }
            function evaluate(src) {
                var re = /\s*(?:(\d+(?:\.\d+)?)|\{([A-Za-z0-9_\-]{1,60})\}|([+\-*\/()]))/y, toks = [], m;
                while (re.lastIndex < src.length && (m = re.exec(src))) toks.push(m);
                if (src.slice(re.lastIndex).trim() !== '' || !toks.length) return null;
                var out = [], ops = [], expect = true, prec = {'+': 1, '-': 1, '*': 2, '/': 2, 'neg': 3};
                for (var i = 0; i < toks.length; i++) {
                    var t = toks[i];
                    if (t[1] !== undefined || t[2] !== undefined) { if (!expect) return null; out.push(t[1] !== undefined ? parseFloat(t[1]) : num(t[2])); expect = false; continue; }
                    var o = t[3];
                    if (o === '(') { if (!expect) return null; ops.push(o); continue; }
                    if (o === ')') { if (expect) return null; while (ops.length && ops[ops.length - 1] !== '(') out.push(ops.pop()); if (!ops.length) return null; ops.pop(); continue; }
                    if (expect) { if (o !== '-') return null; ops.push('neg'); continue; }
                    while (ops.length && ops[ops.length - 1] !== '(' && prec[ops[ops.length - 1]] >= prec[o]) out.push(ops.pop());
                    ops.push(o); expect = true;
                }
                if (expect) return null;
                while (ops.length) { var op = ops.pop(); if (op === '(') return null; out.push(op); }
                var st = [];
                for (var j = 0; j < out.length; j++) {
                    var x = out[j];
                    if (typeof x === 'number') { st.push(x); continue; }
                    if (x === 'neg') { st.push(-st.pop()); continue; }
                    var b = st.pop(), a = st.pop();
                    if (x === '/' && b === 0) return null;
                    st.push(x === '+' ? a + b : x === '-' ? a - b : x === '*' ? a * b : a / b);
                }
                return isFinite(st[0]) ? st[0] : null;
            }
            function calculate() {
                Array.prototype.forEach.call(calcs, function (el) {
                    if (el.hasAttribute('data-qf-pay')) { var p = num(el.getAttribute('data-qf-pay')); el.value = el.textContent = p.toFixed(2); return; }
                    var r = evaluate(el.getAttribute('data-qf-calc') || '');
                    el.value = el.textContent = r === null ? '—' : r.toFixed(parseInt(el.getAttribute('data-qf-decimals'), 10) || 0);
                });
            }
            if (calcs.length) { form.addEventListener('input', calculate); form.addEventListener('change', calculate); calculate(); }
            var steps = form.querySelectorAll('[data-qf-step]'), current = 0;
            function show(i) {
                current = i;
                Array.prototype.forEach.call(steps, function (s, k) { s.hidden = k !== i; });
                var last = i === steps.length - 1, p = form.querySelector('[data-qf-progress]');
                form.querySelector('[data-qf-prev]').hidden = i === 0;
                form.querySelector('[data-qf-next]').hidden = last;
                form.querySelector('[data-qf-submit]').hidden = !last;
                if (p) p.textContent = @json(__('qalam-forms::messages.step_of', ['step' => '__S__', 'total' => '__T__'])).replace('__S__', i + 1).replace('__T__', steps.length);
                var first = steps[i].querySelector('input:not([type=hidden]),select,textarea');
                if (first && document.activeElement && form.contains(document.activeElement)) first.focus();
            }
            function stepValid() {
                var els = steps[current].querySelectorAll('input,select,textarea');
                for (var k = 0; k < els.length; k++) { if (!els[k].disabled && !els[k].checkValidity()) { els[k].reportValidity(); return false; } }
                return true;
            }
            if (steps.length > 1) {
                form.querySelector('[data-qf-next]').addEventListener('click', function () { if (stepValid()) show(current + 1); });
                form.querySelector('[data-qf-prev]').addEventListener('click', function () { show(current - 1); });
            }
            form.addEventListener('submit', function (e) {
                if (!window.fetch) return;
                e.preventDefault();
                var ok = form.querySelector('[data-qf-ok]'), err = form.querySelector('[data-qf-err]'), btn = form.querySelector('button[type=submit]');
                ok.hidden = true; err.hidden = true; btn.disabled = true;
                fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}})
                    .then(function (r) { return r.json().then(function (j) { return {status: r.status, body: j}; }); })
                    .then(function (res) {
                        btn.disabled = false;
                        if (res.status === 200 && res.body.ok) {
                            if (res.body.redirect) { location.href = res.body.redirect; return; }
                            ok.textContent = res.body.message; ok.hidden = false;
                            Array.prototype.forEach.call(form.querySelectorAll('input:not([type=hidden]):not([name=_website]),textarea,select'), function (el) { if (el.type === 'checkbox' || el.type === 'radio') { el.checked = false; } else { el.value = ''; } });
                            if (calcs.length) calculate();
                            if (steps.length > 1) show(0);
                        } else {
                            err.textContent = res.body.message || @json(__('qalam-forms::messages.failed')); err.hidden = false;
                        }
                    })
                    .catch(function () { btn.disabled = false; err.textContent = @json(__('qalam-forms::messages.failed')); err.hidden = false; });
            });
        })();
    </script>
</div>
