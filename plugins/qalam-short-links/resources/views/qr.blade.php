<div style="display:grid;justify-items:center;gap:.8rem;text-align:center">
    <div style="width:min(260px,100%);background:#fff;padding:.4rem;border-radius:.6rem" role="img" aria-label="{{ __('qalam-short-links::messages.qr_for', ['url' => $link->shortUrl()]) }}">{!! str_replace('<svg ', '<svg style="width:100%;height:auto;display:block" ', $svg) !!}</div>
    <code dir="ltr" style="font-size:.95rem">{{ $link->shortUrl() }}</code>
    <small style="opacity:.7">{{ __('qalam-short-links::messages.qr_help') }}</small>
</div>
