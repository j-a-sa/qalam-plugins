<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subject }}</title>
<style>
    body{margin:0;padding:0;background:#eef0f3;font-family:Tahoma,Arial,'Segoe UI',sans-serif;color:#1f2937}
    .qn-body a{color:{{ $color }}}
    .qn-body img{max-width:100%;height:auto}
    .qn-body h1,.qn-body h2,.qn-body h3{color:#111827;line-height:1.4}
    .qn-body h2{border-bottom:2px solid {{ $accent }};padding-bottom:6px}
    .qn-body p,.qn-body li{line-height:1.8;font-size:16px}
    .qn-body ul,.qn-body ol{padding-inline-start:22px;padding-inline-end:0}
    .qn-body blockquote{margin:0;padding-inline-start:14px;border-inline-start:3px solid {{ $accent }}}
</style>
</head>
<body dir="{{ $dir }}">
@if ($preheader)<div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ $preheader }}</div>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="background:#eef0f3">
    <tr><td align="center" style="padding:24px 12px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="max-width:640px;background:#ffffff;border-radius:10px;overflow:hidden">
            <tr><td dir="{{ $dir }}" style="background:{{ $color }};padding:26px 28px;text-align:center">
                @if ($logo)<a href="{{ $siteUrl }}"><img src="{{ $logo }}" alt="{{ $site }}" height="44" style="height:44px;width:auto;border:0;display:inline-block;background:#ffffff;border-radius:6px;padding:4px"></a><br>@endif
                <a href="{{ $siteUrl }}" style="color:#ffffff;text-decoration:none;font-size:24px;font-weight:bold;line-height:1.6">{{ $site }}</a>
                @if ($tagline !== '')<div style="color:#ffffff;opacity:.85;font-size:14px;line-height:1.6">{{ $tagline }}</div>@endif
            </td></tr>
            <tr><td dir="{{ $dir }}" style="padding:10px 28px;background:#f8fafc;border-bottom:1px solid #e5e7eb;font-size:13px;color:#4b5563;text-align:{{ $align }}">{{ $date }}</td></tr>
            <tr><td class="qn-body" dir="{{ $dir }}" style="padding:24px 28px 28px;text-align:{{ $align }}">{!! $body !!}</td></tr>
            <tr><td dir="{{ $dir }}" style="background:#1f2937;padding:20px 28px;font-size:12px;color:#d1d5db;text-align:center;line-height:1.8">
                <a href="{{ $siteUrl }}" style="color:#ffffff;text-decoration:none;font-weight:bold">{{ $site }}</a>
                @if ($address !== '')<br>{{ $address }}@endif
                <br>{{ __('qalam-newsletter::messages.footer_reason', ['site' => $site], $locale) }}
                @if ($unsubscribe)<br><a href="{{ $unsubscribe }}" style="color:#d1d5db">{{ __('qalam-newsletter::messages.unsubscribe', [], $locale) }}</a>@endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
