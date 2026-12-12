<div class="qs-bank">
    <p>{{ __('qalam-store::messages.bank_intro', ['amount' => $amount]) }}</p>
    <dl style="display:grid;grid-template-columns:max-content 1fr;gap:.35rem 1rem;margin:0">
        @if ($bank !== '')<dt>{{ __('qalam-store::messages.bank_name') }}</dt><dd style="margin:0">{{ $bank }}</dd>@endif
        @if ($holder !== '')<dt>{{ __('qalam-store::messages.bank_holder') }}</dt><dd style="margin:0">{{ $holder }}</dd>@endif
        <dt>IBAN</dt><dd style="margin:0"><bdi dir="ltr" style="font-family:monospace">{{ trim(chunk_split($iban, 4, ' ')) }}</bdi></dd>
        <dt>{{ __('qalam-store::messages.bank_reference') }}</dt><dd style="margin:0"><bdi dir="ltr">{{ $reference }}</bdi></dd>
    </dl>
</div>
