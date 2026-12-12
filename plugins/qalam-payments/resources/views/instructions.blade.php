<div class="qalam-payments">
    @if ($message !== '')<p role="alert" style="margin:0 0 .6rem;color:#b91c1c">{{ $message }}</p>@endif
    <p style="margin:0 0 .6rem">{{ __('qalam-payments::messages.pay_intro') }}</p>
    <a href="{{ $url }}" style="display:inline-block;padding:.6rem 1.2rem;border-radius:.5rem;background:#111827;color:#fff;text-decoration:none;font-weight:600">{{ __('qalam-payments::messages.pay_now') }}</a>
</div>
