<div class="qh">
    @include('qalam-helpdesk::styles')
    <div class="qh-meta">
        <span class="qh-tag" dir="ltr">{{ $ticket->reference }}</span>
        <span class="qh-tag">{{ __('qalam-helpdesk::messages.status_'.$ticket->status) }}</span>
        @if ($ticket->category)<span class="qh-tag">{{ $ticket->category }}</span>@endif
    </div>
    @if ($notice)<p class="qh-note qh-ok" role="status">{{ $notice }}</p>@endif
    <div class="qh-thread">
        @foreach ($messages as $message)
            <div class="qh-msg {{ $message->author === 'staff' ? 'qh-staff' : '' }}">
                <div class="qh-who">{{ $message->author === 'staff' ? __('qalam-helpdesk::messages.team') : $ticket->name }} · {{ qalam_date($message->created_at, true) }}</div>
                <div class="qh-body">{{ $message->body }}</div>
                @if ($message->file_path)<div><a class="qh-file" href="{{ route('qalam-helpdesk.file', ['message' => $message->id, 'k' => $key]) }}" rel="nofollow">📎 {{ $message->file_name }}</a></div>@endif
            </div>
        @endforeach
    </div>
    <form method="post" action="{{ $reply }}" enctype="multipart/form-data" id="reply">
        <h2>{{ $ticket->status === 'closed' ? __('qalam-helpdesk::messages.reopen_title') : __('qalam-helpdesk::messages.reply_title') }}</h2>
        <label>{{ __('qalam-helpdesk::messages.body') }}<textarea name="body" required maxlength="{{ \QalamHelpdesk\Desk::BODY_MAX }}"></textarea></label>
        @if ($attachments)
            <label>{{ __('qalam-helpdesk::messages.file') }} <small>{{ __('qalam-helpdesk::messages.file_help', ['size' => (int) (\QalamHelpdesk\Desk::FILE_MAX_KB / 1024)]) }}</small><input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg,.webp"></label>
        @endif
        <input type="hidden" name="k" value="{{ $key }}">
        <input type="hidden" name="_locale" value="{{ $locale }}">
        <button type="submit">{{ __('qalam-helpdesk::messages.send') }}</button>
    </form>
    @if ($ticket->status !== 'closed')
        <form method="post" action="{{ $close }}" style="border:0;padding:0">
            <input type="hidden" name="k" value="{{ $key }}">
            <button type="submit" class="qh-quiet">{{ __('qalam-helpdesk::messages.close_ticket') }}</button>
        </form>
    @endif
</div>
