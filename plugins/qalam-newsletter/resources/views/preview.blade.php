<div style="display:grid;gap:1.25rem">
    @foreach ($emails as $email)
        <div>
            @if (($email['title'] ?? '') !== '')<p style="margin:0 0 .4rem;font-weight:600">{{ $email['title'] }}</p>@endif
            <iframe srcdoc="{{ $email['html'] }}" sandbox title="{{ $email['title'] ?? '' }}" style="width:100%;height:560px;border:1px solid rgba(127,127,127,.3);border-radius:.6rem;background:#fff"></iframe>
        </div>
    @endforeach
</div>
