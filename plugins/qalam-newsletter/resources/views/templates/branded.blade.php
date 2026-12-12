<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subject }}</title>
<style>
    body{margin:0;padding:0;background:#f3f4f6;font-family:Tahoma,Arial,'Segoe UI',sans-serif;color:#1f2937}
    .qn-body a{color:{{ $color }}}
    .qn-body img{max-width:100%;height:auto}
    .qn-body h1,.qn-body h2,.qn-body h3{color:#111827;line-height:1.4}
    .qn-body p,.qn-body li{line-height:1.8;font-size:16px}
    .qn-body ul,.qn-body ol{padding-inline-start:22px;padding-inline-end:0}
    .qn-body blockquote{margin:0;padding-inline-start:14px;border-inline-start:3px solid {{ $accent }}}
</style>
</head>
<body dir="{{ $dir }}">
@if ($preheader)<div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ $preheader }}</div>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="background:#f3f4f6">
    <tr><td align="center" style="padding:24px 12px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="max-width:620px;background:#ffffff;border-radius:12px;overflow:hidden;border-top:4px solid {{ $color }}">
            <tr><td dir="{{ $dir }}" style="padding:20px 28px 8px;text-align:{{ $align }}">
                <a href="{{ $siteUrl }}" style="color:{{ $color }};text-decoration:none;font-size:20px;font-weight:bold">@if ($logo)<img src="{{ $logo }}" alt="{{ $site }}" height="40" style="height:40px;width:auto;border:0;display:inline-block">@else{{ $site }}@endif</a>
            </td></tr>
            <tr><td class="qn-body" dir="{{ $dir }}" style="padding:12px 28px 28px;text-align:{{ $align }}">{!! $body !!}</td></tr>
        </table>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="max-width:620px">
            <tr><td dir="{{ $dir }}" style="padding:16px 28px;font-size:12px;color:#6b7280;text-align:center;line-height:1.7">
                {{ $site }}@if ($address !== '') · {{ $address }}@endif
                @if ($unsubscribe)<br><a href="{{ $unsubscribe }}" style="color:#6b7280">{{ __('qalam-newsletter::messages.unsubscribe', [], $locale) }}</a>@endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
