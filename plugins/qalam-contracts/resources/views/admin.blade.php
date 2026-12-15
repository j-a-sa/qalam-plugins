@php($t = fn ($key, $r = []) => __('qalam-contracts::messages.'.$key, $r))
@php($contract = $this->record)
<x-filament-panels::page>
    <style>
        .qka{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:1rem;align-items:start}
        .qka-card{padding:1.1rem 1.2rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem;background:var(--qka-bg,transparent)}
        .qka-card h3{margin:0 0 .6rem;font-weight:700}
        .qka-doc{line-height:1.85;overflow-wrap:anywhere}
        .qka-doc h1,.qka-doc h2,.qka-doc h3{font-weight:700;margin:1rem 0 .3rem}
        .qka-doc ul{list-style:disc;padding-inline-start:1.4rem}
        .qka-doc ol{list-style:decimal;padding-inline-start:1.4rem}
        .qka dl{display:grid;grid-template-columns:auto 1fr;gap:.35rem .8rem;margin:0;font-size:.9rem}
        .qka dt{opacity:.65}
        .qka dd{margin:0;overflow-wrap:anywhere}
        .qka-hash{font-family:ui-monospace,monospace;font-size:.75rem}
        .qka-ok{color:#15803d;font-weight:700}
        .qka-bad{color:#b91c1c;font-weight:700}
        .qka-side{display:grid;gap:1rem}
        .qka-link{display:flex;gap:.4rem}
        .qka-link input{flex:1;min-width:0;padding:.4rem .6rem;border:1px solid rgba(127,127,127,.35);border-radius:.5rem;font-size:.8rem;background:transparent}
        .qka img{max-width:220px;background:#fff;border-radius:.4rem;border:1px solid rgba(127,127,127,.25)}
        @media (max-width:900px){.qka{grid-template-columns:1fr}}
    </style>
    <div class="qka">
        <div class="qka-card"><div class="qka-doc">{!! $contract->html() !!}</div></div>
        <div class="qka-side">
            <div class="qka-card">
                <h3>{{ $t('details') }}</h3>
                <dl>
                    <dt>{{ $t('status') }}</dt><dd>{{ $t('status_'.$contract->status) }}</dd>
                    <dt>{{ $t('client') }}</dt><dd>{{ $contract->client_name }}@if ($contract->client_company) · {{ $contract->client_company }}@endif</dd>
                    <dt>{{ $t('client_email') }}</dt><dd dir="ltr">{{ $contract->client_email }}</dd>
                    @if ($contract->valid_until)<dt>{{ $t('valid_until') }}</dt><dd>{{ qalam_admin_date($contract->valid_until, false) }}</dd>@endif
                    @if ($contract->sent_at)<dt>{{ $t('sent_at') }}</dt><dd>{{ qalam_admin_date($contract->sent_at) }}</dd>@endif
                    @if ($contract->viewed_at)<dt>{{ $t('viewed_at') }}</dt><dd>{{ qalam_admin_date($contract->viewed_at) }}</dd>@endif
                    @if ($url = $this->quotationUrl())<dt>{{ $t('quotation') }}</dt><dd><a href="{{ $url }}" class="text-primary-600 underline">{{ $t('open') }}</a></dd>@endif
                    @if ($contract->declined_at)<dt>{{ $t('declined_at') }}</dt><dd>{{ qalam_admin_date($contract->declined_at) }}</dd><dt>{{ $t('decline_reason') }}</dt><dd>{{ $contract->decline_reason ?: '—' }}</dd>@endif
                </dl>
            </div>
            @if (in_array($contract->status, ['sent', 'signed'], true))
                <div class="qka-card">
                    <h3>{{ $t('client_link') }}</h3>
                    <div class="qka-link"><input type="text" readonly value="{{ $contract->link() }}" dir="ltr" aria-label="{{ $t('client_link') }}"></div>
                </div>
            @endif
            @if ($contract->status === 'signed')
                <div class="qka-card">
                    <h3>{{ $t('signature_record') }}</h3>
                    @if ($contract->signature)<img src="{{ $contract->signature }}" alt="{{ $t('drawn_signature') }}" style="margin-bottom:.6rem">@endif
                    <dl>
                        <dt>{{ $t('signer') }}</dt><dd>{{ $contract->signer_name }}</dd>
                        <dt>{{ $t('client_email') }}</dt><dd dir="ltr">{{ $contract->signer_email }}</dd>
                        <dt>{{ $t('signed_at') }}</dt><dd>{{ qalam_admin_date($contract->signed_at) }}</dd>
                        <dt>{{ $t('ip') }}</dt><dd dir="ltr">{{ $contract->signer_ip }}</dd>
                        <dt>{{ $t('browser') }}</dt><dd dir="ltr" style="font-size:.75rem">{{ $contract->signer_agent }}</dd>
                        <dt>SHA-256</dt><dd class="qka-hash" dir="ltr">{{ $contract->signed_hash }}</dd>
                        <dt>{{ $t('integrity') }}</dt><dd>@if ($contract->intact())<span class="qka-ok">{{ $t('intact') }}</span>@else<span class="qka-bad">{{ $t('not_intact') }}</span>@endif</dd>
                    </dl>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
