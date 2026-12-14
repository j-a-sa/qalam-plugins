<style>
.qgb{max-width:32rem;--qgb-line:color-mix(in srgb,currentColor 14%,transparent);--qgb-soft:color-mix(in srgb,currentColor 5%,transparent)}
.qgb form{display:grid;gap:.8rem;padding:1.2rem;border:1px solid var(--qgb-line);border-radius:14px;margin-top:1rem}
.qgb label{display:grid;gap:.3rem;font-weight:600}
.qgb input[type=text]{font:inherit;padding:.55rem .7rem;border:1px solid var(--qgb-line);border-radius:.5rem;background:transparent;color:inherit;letter-spacing:.08em}
.qgb button{font:inherit;padding:.55rem 1rem;border:0;border-radius:.5rem;background:var(--q-primary,#0f3d3e);color:#fff;font-weight:600;cursor:pointer;justify-self:start}
.qgb-hp{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
.qgb-result{padding:1rem 1.2rem;border-radius:14px;background:var(--qgb-soft);border:1px solid var(--qgb-line);margin-top:1rem}
.qgb-result strong{display:block;font-size:2rem;line-height:1.2}
.qgb-error{padding:.8rem 1rem;border-radius:12px;background:color-mix(in srgb,#dc2626 10%,transparent);margin-top:1rem}
</style>
<div class="qgb">
    <h1 class="q-article__title">{{ __('qalam-store::giftcards.balance_title') }}</h1>
    <p>{{ __('qalam-store::giftcards.balance_intro') }}</p>
    @if (isset($result['balance']))
        <div class="qgb-result" role="status">
            <span>{{ __('qalam-store::giftcards.balance_card', ['card' => $result['masked']]) }}</span>
            <strong>{{ $result['balance'] }}</strong>
            <span>{{ $result['expires'] ? __('qalam-store::giftcards.balance_expires', ['date' => $result['expires']]) : __('qalam-store::giftcards.balance_no_expiry') }}</span>
        </div>
    @elseif (isset($result['error']))
        <p class="qgb-error" role="alert">{{ $result['error'] }}</p>
    @endif
    <form method="post" action="{{ $action }}" autocomplete="off">
        <label>{{ __('qalam-store::giftcards.balance_code') }}<input type="text" name="code" required maxlength="40" dir="ltr" autocomplete="off" spellcheck="false" placeholder="XXXX-XXXX-XXXX-XXXX"></label>
        <div class="qgb-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
        <input type="hidden" name="_t" value="{{ $token }}">
        {!! $captcha !!}
        <button type="submit">{{ __('qalam-store::giftcards.balance_check') }}</button>
    </form>
</div>
