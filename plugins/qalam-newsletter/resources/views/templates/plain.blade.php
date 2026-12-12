<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subject }}</title>
<style>
    body{margin:0;padding:0;background:#ffffff;font-family:Tahoma,Arial,'Segoe UI',sans-serif;color:#1f2937}
    .qn-body a{color:#1d4ed8}
    .qn-body img{max-width:100%;height:auto}
    .qn-body h1,.qn-body h2,.qn-body h3{line-height:1.4}
    .qn-body p,.qn-body li{line-height:1.8;font-size:16px}
    .qn-body ul,.qn-body ol{padding-inline-start:22px;padding-inline-end:0}
</style>
</head>
<body dir="{{ $dir }}">
@if ($preheader)<div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ $preheader }}</div>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}">
    <tr><td align="center" style="padding:20px 12px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="max-width:600px">
            <tr><td class="qn-body" dir="{{ $dir }}" style="text-align:{{ $align }}">{!! $body !!}</td></tr>
            <tr><td dir="{{ $dir }}" style="padding-top:24px;font-size:12px;color:#6b7280;text-align:{{ $align }};line-height:1.7">
                {{ $site }}@if ($address !== '') · {{ $address }}@endif
                @if ($unsubscribe)<br><a href="{{ $unsubscribe }}" style="color:#6b7280">{{ __('qalam-newsletter::messages.unsubscribe', [], $locale) }}</a>@endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
