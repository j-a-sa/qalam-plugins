(function () {
    'use strict';

    if (window.QalamCaptcha) {
        window.QalamCaptcha.scan();
        return;
    }

    var CSS = '.qalam-captcha{margin:.35rem 0;flex-basis:100%;grid-column:1/-1;min-width:0;max-width:100%}'
        + '.qalam-captcha-msg{color:#b91c1c;font-size:.88rem;margin:.35rem 0 0}'
        + '.qalam-captcha-msg[hidden]{display:none!important}'
        + '.qalam-captcha-q{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center}'
        + '.qalam-captcha-q img{display:block;height:48px;width:auto;max-width:100%;border-radius:.45rem;border:1px solid rgba(127,127,127,.35);background:#fff}'
        + '.qalam-captcha-q button{display:inline-flex;align-items:center;justify-content:center;width:2.4rem!important;height:2.4rem;padding:0!important;border:1px solid rgba(127,127,127,.35)!important;border-radius:50%!important;background:transparent!important;color:inherit!important;cursor:pointer;font:inherit}'
        + '.qalam-captcha-q button svg{width:1.1rem;height:1.1rem}'
        + '.qalam-captcha-answer{box-sizing:border-box;min-height:2.4rem;padding:.45rem .7rem;border:1px solid rgba(127,127,127,.35);border-radius:.5rem;background:transparent;color:inherit;font:inherit}'
        + '.qalam-captcha .qalam-captcha-q input.qalam-captcha-answer{flex:1 1 8rem!important;width:auto!important;max-width:13rem!important;min-width:6rem;letter-spacing:.2em;text-align:center!important}'
        + '.qalam-captcha .qalam-captcha-q input.qalam-captcha-answer::placeholder{letter-spacing:normal}'
        + '.qalam-captcha-pow{display:inline-flex;align-items:center;gap:.6rem;padding:.55rem .9rem;border:1px solid rgba(127,127,127,.35);border-radius:.6rem;font-size:.9rem;line-height:1.3;max-width:100%}'
        + '.qalam-captcha-pow i{flex:none;width:1.1rem;height:1.1rem;border-radius:50%;border:2px solid rgba(127,127,127,.45);box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center}'
        + '.qalam-captcha-pow[data-state=busy] i{border-top-color:transparent;animation:qalam-captcha-spin .8s linear infinite}'
        + '.qalam-captcha-pow[data-state=done] i{border-color:#16a34a;background:#16a34a}'
        + '.qalam-captcha-pow[data-state=done] i:after{content:"";width:.3rem;height:.55rem;border:solid #fff;border-width:0 2px 2px 0;transform:translateY(-1px) rotate(45deg)}'
        + '.qalam-captcha-pow[data-state=error] i{border-color:#b91c1c}'
        + '.qalam-captcha-pow button{border:0!important;background:none!important;color:inherit!important;text-decoration:underline;cursor:pointer;padding:0!important;font:inherit;width:auto!important}'
        + '@keyframes qalam-captcha-spin{to{transform:rotate(360deg)}}'
        + '@media (prefers-reduced-motion:reduce){.qalam-captcha-pow[data-state=busy] i{animation:none}}';

    var REFRESH = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>';

    var loading = {};

    function load(src) {
        if (!loading[src]) {
            loading[src] = new Promise(function (resolve, reject) {
                var s = document.createElement('script');
                s.src = src;
                s.async = true;
                s.onload = resolve;
                s.onerror = function () { delete loading[src]; reject(new Error('load')); };
                document.head.appendChild(s);
            });
        }
        return loading[src];
    }

    function until(test, ms) {
        return new Promise(function (resolve, reject) {
            var start = Date.now();
            (function tick() {
                var value;
                try { value = test(); } catch (x) { value = null; }
                if (value) { resolve(value); return; }
                if (Date.now() - start > (ms || 20000)) { reject(new Error('timeout')); return; }
                setTimeout(tick, 80);
            })();
        });
    }

    function el(tag, cls, attrs) {
        var node = document.createElement(tag);
        if (cls) node.className = cls;
        for (var k in attrs || {}) node.setAttribute(k, attrs[k]);
        return node;
    }

    function hidden(name) {
        return el('input', '', {type: 'hidden', name: name, value: ''});
    }

    function scheme(cfg) {
        if (cfg.theme !== 'auto') return cfg.theme;
        return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    function getJson(url) {
        return fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + '_=' + Date.now(), {credentials: 'same-origin', headers: {'Accept': 'application/json'}, cache: 'no-store'})
            .then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.json(); });
    }

    var FRESH = 9 * 60 * 1000;

    var K = [0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5, 0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174, 0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da, 0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967, 0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85, 0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070, 0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3, 0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2];
    var W = new Int32Array(64);

    function sha256(text) {
        var len = text.length, blocks = ((len + 8) >> 6) + 1, words = new Int32Array(blocks * 16), i;
        for (i = 0; i < len; i++) words[i >> 2] |= (text.charCodeAt(i) & 0xff) << (24 - (i & 3) * 8);
        words[len >> 2] |= 0x80 << (24 - (len & 3) * 8);
        words[blocks * 16 - 1] = len * 8;
        var h0 = 0x6a09e667, h1 = 0xbb67ae85, h2 = 0x3c6ef372, h3 = 0xa54ff53a, h4 = 0x510e527f, h5 = 0x9b05688c, h6 = 0x1f83d9ab, h7 = 0x5be0cd19;
        for (var b = 0; b < words.length; b += 16) {
            var a = h0, bb = h1, c = h2, d = h3, e = h4, f = h5, g = h6, h = h7, t1, t2, x, y;
            for (i = 0; i < 64; i++) {
                if (i < 16) {
                    W[i] = words[b + i];
                } else {
                    x = W[i - 15]; y = W[i - 2];
                    W[i] = (((x >>> 7) | (x << 25)) ^ ((x >>> 18) | (x << 14)) ^ (x >>> 3)) + W[i - 7] + (((y >>> 17) | (y << 15)) ^ ((y >>> 19) | (y << 13)) ^ (y >>> 10)) + W[i - 16] | 0;
                }
                t1 = h + (((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7))) + ((e & f) ^ (~e & g)) + K[i] + W[i] | 0;
                t2 = (((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10))) + ((a & bb) ^ (a & c) ^ (bb & c)) | 0;
                h = g; g = f; f = e; e = d + t1 | 0; d = c; c = bb; bb = a; a = t1 + t2 | 0;
            }
            h0 = h0 + a | 0; h1 = h1 + bb | 0; h2 = h2 + c | 0; h3 = h3 + d | 0; h4 = h4 + e | 0; h5 = h5 + f | 0; h6 = h6 + g | 0; h7 = h7 + h | 0;
        }
        var out = '', parts = [h0, h1, h2, h3, h4, h5, h6, h7];
        for (i = 0; i < 8; i++) out += ('00000000' + (parts[i] >>> 0).toString(16)).slice(-8);
        return out;
    }

    function work(ch) {
        return new Promise(function (resolve, reject) {
            var n = 0, max = ch.maxnumber;
            (function step() {
                var end = Math.min(n + 4000, max);
                for (; n <= end; n++) {
                    if (sha256(ch.salt + n) === ch.challenge) { resolve(n); return; }
                }
                if (n > max) { reject(new Error('unsolved')); return; }
                setTimeout(step, 0);
            })();
        });
    }

    var providers = {
        turnstile: {
            init: function (w) {
                load('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit')
                    .then(function () { return until(function () { return window.turnstile; }); })
                    .then(function (ts) {
                        w.id = ts.render(w.slot, {
                            sitekey: w.cfg.sitekey, theme: w.cfg.theme, language: w.cfg.lang, action: w.cfg.action,
                            callback: function (token) { w.token = token; w.say(''); },
                            'expired-callback': function () { w.token = ''; },
                            'error-callback': function () { w.token = ''; }
                        });
                    })
                    .catch(function () { w.say(w.m.error); });
            },
            ready: function (w) { return !!w.token; },
            prepare: function (w) { return until(function () { return w.token; }, 15000); },
            reset: function (w) { w.token = ''; if (w.id !== undefined && window.turnstile) window.turnstile.reset(w.id); }
        },
        recaptcha_v2: {
            init: function (w) {
                load('https://www.google.com/recaptcha/api.js?render=explicit&hl=' + encodeURIComponent(w.cfg.lang))
                    .then(function () { return until(function () { return window.grecaptcha && window.grecaptcha.render && window.grecaptcha; }); })
                    .then(function (g) {
                        w.id = g.render(w.slot, {
                            sitekey: w.cfg.sitekey, theme: scheme(w.cfg),
                            callback: function (token) { w.token = token; w.say(''); },
                            'expired-callback': function () { w.token = ''; }
                        });
                    })
                    .catch(function () { w.say(w.m.error); });
            },
            ready: function (w) { return !!w.token; },
            prepare: function () { return Promise.reject(new Error('complete')); },
            reset: function (w) { w.token = ''; if (w.id !== undefined && window.grecaptcha) window.grecaptcha.reset(w.id); }
        },
        hcaptcha: {
            init: function (w) {
                load('https://js.hcaptcha.com/1/api.js?render=explicit&recaptchacompat=off&hl=' + encodeURIComponent(w.cfg.lang))
                    .then(function () { return until(function () { return window.hcaptcha && window.hcaptcha.render && window.hcaptcha; }); })
                    .then(function (h) {
                        w.id = h.render(w.slot, {
                            sitekey: w.cfg.sitekey, theme: scheme(w.cfg),
                            callback: function (token) { w.token = token; w.say(''); },
                            'expired-callback': function () { w.token = ''; },
                            'error-callback': function () { w.token = ''; }
                        });
                    })
                    .catch(function () { w.say(w.m.error); });
            },
            ready: function (w) { return !!w.token; },
            prepare: function () { return Promise.reject(new Error('complete')); },
            reset: function (w) { w.token = ''; if (w.id !== undefined && window.hcaptcha) window.hcaptcha.reset(w.id); }
        },
        recaptcha_v3: {
            lazy: true,
            init: function (w) {
                w.input = hidden('g-recaptcha-response');
                w.slot.appendChild(w.input);
            },
            start: function (w) {
                return load('https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(w.cfg.sitekey));
            },
            ready: function (w) { return !!w.input.value && Date.now() - w.at < 90000; },
            prepare: function (w) {
                return w.start()
                    .then(function () { return until(function () { return window.grecaptcha && window.grecaptcha.execute && window.grecaptcha; }); })
                    .then(function (g) { return new Promise(function (resolve) { g.ready(resolve); }).then(function () { return g.execute(w.cfg.sitekey, {action: w.cfg.action}); }); })
                    .then(function (token) { w.input.value = token; w.at = Date.now(); });
            },
            reset: function (w) { w.input.value = ''; w.at = 0; }
        },
        pow: {
            lazy: true,
            init: function (w) {
                w.input = hidden('qalam_captcha');
                w.box.appendChild(w.input);
                w.badge = el('div', 'qalam-captcha-pow', {'data-state': 'idle', 'aria-live': 'polite'});
                w.badge.appendChild(el('i', '', {'aria-hidden': 'true'}));
                w.text = el('span');
                w.text.textContent = w.m.label;
                w.badge.appendChild(w.text);
                w.slot.appendChild(w.badge);
            },
            state: function (w, state, text) {
                w.badge.setAttribute('data-state', state);
                w.text.textContent = text;
                var old = w.badge.querySelector('button');
                if (old) old.remove();
                if (state === 'error') {
                    var again = el('button', '', {type: 'button'});
                    again.textContent = w.m.retry;
                    again.addEventListener('click', function () { w.start(); });
                    w.badge.appendChild(again);
                }
            },
            start: function (w) {
                var p = providers.pow;
                if (w.job) return w.job;
                p.state(w, 'busy', w.m.verifying);
                w.job = getJson(w.cfg.challenge).then(function (ch) {
                    return work(ch).then(function (number) {
                        w.input.value = btoa(JSON.stringify({algorithm: ch.algorithm, challenge: ch.challenge, number: number, salt: ch.salt, signature: ch.signature}));
                        w.at = Date.now();
                        p.state(w, 'done', w.m.verified);
                    });
                }).catch(function (e) {
                    w.job = null;
                    p.state(w, 'error', w.m.error);
                    throw e;
                });
                return w.job;
            },
            ready: function (w) { return !!w.input.value && Date.now() - w.at < FRESH; },
            prepare: function (w) {
                if (w.input.value) providers.pow.reset(w, true);
                return w.start();
            },
            reset: function (w, quiet) {
                w.input.value = '';
                w.job = null;
                if (!quiet) w.start();
            }
        },
        question: {
            init: function (w) {
                var p = providers.question;
                w.id = hidden('qalam_captcha_id');
                w.img = el('img', '', {alt: w.m.image_alt, height: '48', decoding: 'async'});
                w.answer = el('input', 'qalam-captcha-answer', {
                    type: 'text', name: 'qalam_captcha_answer', autocomplete: 'off', autocapitalize: 'characters', spellcheck: 'false',
                    maxlength: '12', dir: 'ltr', 'aria-label': w.m.answer, placeholder: w.m.answer, inputmode: w.cfg.numeric ? 'numeric' : 'text'
                });
                var again = el('button', '', {type: 'button', title: w.m.refresh, 'aria-label': w.m.refresh});
                again.innerHTML = REFRESH;
                again.addEventListener('click', function () { p.fetch(w); w.answer.focus(); });
                w.answer.addEventListener('input', function () { w.say(''); });
                var row = el('div', 'qalam-captcha-q');
                row.appendChild(w.img);
                row.appendChild(again);
                row.appendChild(w.answer);
                w.slot.appendChild(row);
                w.box.appendChild(w.id);
                p.fetch(w);
            },
            fetch: function (w) {
                w.id.value = '';
                w.answer.value = '';
                return getJson(w.cfg.challenge).then(function (d) {
                    w.img.src = d.image;
                    w.id.value = d.id;
                    w.at = Date.now();
                }).catch(function () { w.say(w.m.error); });
            },
            ready: function (w) { return !!w.id.value && w.answer.value.trim() !== '' && Date.now() - w.at < FRESH; },
            prepare: function (w) {
                if (!w.id.value || Date.now() - w.at >= FRESH) {
                    return providers.question.fetch(w).then(function () { throw new Error('answer'); });
                }
                return Promise.reject(new Error('answer'));
            },
            reset: function (w) { providers.question.fetch(w); }
        }
    };

    providers.image = providers.question;
    providers.math = providers.question;

    function Widget(box, cfg) {
        var w = this;
        w.box = box;
        w.cfg = cfg;
        w.m = cfg.messages || {};
        w.p = providers[cfg.provider];
        w.form = box.closest ? box.closest('form') : null;
        w.slot = el('div', 'qalam-captcha-slot');
        w.msg = el('p', 'qalam-captcha-msg', {role: 'alert'});
        w.msg.hidden = true;
        box.appendChild(w.slot);
        box.appendChild(w.msg);
        w.p.init(w);
        if (w.p.lazy && w.form) {
            var kick = function () { w.start(); };
            w.form.addEventListener('focusin', kick, {once: true});
            w.form.addEventListener('pointerdown', kick, {once: true});
        }
    }

    Widget.prototype.say = function (text) {
        this.msg.textContent = text || '';
        this.msg.hidden = !text;
    };

    Widget.prototype.start = function () {
        var w = this;
        return w.p.start ? w.p.start(w).catch(function () {}) : Promise.resolve();
    };

    Widget.prototype.ready = function () { return this.p.ready(this); };

    Widget.prototype.prepare = function () {
        var w = this;
        return w.p.prepare(w).then(function () { w.say(''); }, function (e) {
            var reason = e && e.message;
            if (reason === 'answer') {
                w.say(w.m.answer);
                if (w.answer) w.answer.focus();
            } else if (reason === 'complete' || reason === 'timeout') {
                w.say(w.m.complete);
            } else {
                w.say(w.m.error);
            }
            throw e;
        });
    };

    Widget.prototype.reset = function () { this.p.reset(this); };

    function bind(box) {
        if (box.__qalamCaptcha) return;
        var cfg;
        try { cfg = JSON.parse(box.getAttribute('data-qalam-captcha')); } catch (x) { return; }
        if (!cfg || !providers[cfg.provider]) return;
        box.__qalamCaptcha = new Widget(box, cfg);
    }

    function scan() {
        if (!document.getElementById('qalam-captcha-style')) {
            var style = el('style', '', {id: 'qalam-captcha-style'});
            style.textContent = CSS;
            document.head.appendChild(style);
        }
        Array.prototype.forEach.call(document.querySelectorAll('[data-qalam-captcha]'), bind);
    }

    function widgetOf(target) {
        var box = target && target.querySelector ? (target.matches && target.matches('[data-qalam-captcha]') ? target : target.querySelector('[data-qalam-captcha]')) : null;
        return box && box.__qalamCaptcha;
    }

    function afterSubmit(w, e) {
        setTimeout(function () { if (e.defaultPrevented) w.reset(); }, 0);
    }

    window.addEventListener('submit', function (e) {
        var form = e.target, w = widgetOf(form);
        if (!w) return;

        if (w.passing || w.ready()) {
            w.passing = false;
            afterSubmit(w, e);
            return;
        }

        e.preventDefault();
        e.stopImmediatePropagation();
        if (w.busy) return;
        w.busy = true;

        w.prepare().then(function () {
            w.busy = false;
            w.passing = true;
            var submitter = e.submitter && e.submitter.form === form ? e.submitter : undefined;
            if (form.requestSubmit) {
                form.requestSubmit(submitter);
            } else {
                form.submit();
            }
            w.passing = false;
        }, function () { w.busy = false; });
    }, true);

    window.QalamCaptcha = {
        scan: scan,
        reset: function (target) { var w = widgetOf(target); if (w) w.reset(); },
        sha256: sha256
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
})();
