@php($t = fn ($key, $r = []) => __('qalam-contracts::messages.'.$key, $r))
<html dir="{{ \App\Support\Locales::dir($locale) }}" lang="{{ $locale }}">
<head>
<style>
body{font-family:plex;font-size:10.5pt;line-height:1.75;color:#111827}
h1.title{font-size:16pt;margin:0 0 2mm}
.meta{color:#4b5563;font-size:9pt;margin-bottom:5mm}
table.parties{width:100%;border-collapse:collapse;margin-bottom:5mm}
table.parties td{width:50%;border:0.3mm solid #d1d5db;padding:3mm;vertical-align:top}
.label{color:#6b7280;font-size:8.5pt}
.body h1,.body h2,.body h3{font-size:12pt;margin:4mm 0 1mm}
.seal{border:0.5mm solid #16a34a;padding:4mm;margin-top:6mm}
.seal td{padding:1mm 2mm;font-size:9pt;vertical-align:top}
.hash{font-family:monospace;font-size:7.5pt}
.stamp{color:#b45309;font-weight:bold;font-size:11pt;margin-top:6mm}
</style>
</head>
<body>
<h1 class="title">{{ $contract->title }}</h1>
<div class="meta">{{ $t('number') }}: {{ $contract->number }} · {{ $t('status') }}: {{ $t('status_'.$contract->status) }}</div>
<table class="parties"><tr>
<td><div class="label">{{ $t('first_party') }}</div>{{ \QalamContracts\Contracts::siteTitle($contract->locale) }}</td>
<td><div class="label">{{ $t('second_party') }}</div>{{ $contract->client_name }}@if ($contract->client_company)<br>{{ $contract->client_company }}@endif<br><span dir="ltr">{{ $contract->client_email }}</span></td>
</tr></table>
<div class="body">{!! $contract->html() !!}</div>
@if ($contract->status === 'signed')
<div class="seal">
<strong>{{ $t('signature_record') }}</strong>
@if ($signature)<div><img src="{{ $signature }}" style="height:22mm"></div>@endif
<table>
<tr><td class="label">{{ $t('signer') }}</td><td>{{ $contract->signer_name }}</td></tr>
<tr><td class="label">{{ $t('signed_at') }}</td><td>{{ qalam_date($contract->signed_at, true) }}</td></tr>
<tr><td class="label">{{ $t('ip') }}</td><td dir="ltr">{{ $contract->signer_ip }}</td></tr>
<tr><td class="label">SHA-256</td><td class="hash" dir="ltr">{{ $contract->signed_hash }}</td></tr>
</table>
</div>
@else
<div class="stamp">{{ $t('not_signed_copy') }}</div>
@endif
</body>
</html>
