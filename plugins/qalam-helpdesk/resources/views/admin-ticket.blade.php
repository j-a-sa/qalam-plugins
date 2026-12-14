<x-filament-panels::page>
    @php($ticket = $this->record)
    <x-filament::section>
        <div style="display:flex;gap:1.2rem;flex-wrap:wrap;font-size:.9rem">
            <span dir="ltr"><strong>{{ $ticket->reference }}</strong></span>
            <span>{{ $ticket->name }} · <span dir="ltr">{{ $ticket->email }}</span></span>
            <span>{{ __('qalam-helpdesk::messages.status_'.$ticket->status) }}</span>
            <span>{{ __('qalam-helpdesk::messages.priority_'.$ticket->priority) }}</span>
            @if ($ticket->category)<span>{{ $ticket->category }}</span>@endif
            <span>{{ __('qalam-helpdesk::messages.assigned') }}: {{ $ticket->assignee?->name ?? '—' }}</span>
        </div>
    </x-filament::section>
    <div style="display:flex;flex-direction:column;gap:.7rem;max-width:820px">
        @foreach ($this->thread() as $message)
            <div style="padding:.8rem 1rem;border-radius:.8rem;line-height:1.8;{{ $message->internal ? 'background:#fffbeb;border:1px dashed #d97706' : ($message->author === 'staff' ? 'background:#ecfdf3' : 'background:rgba(127,127,127,.1)') }}">
                <div style="font-size:.75rem;opacity:.7;margin-bottom:.3rem">
                    {{ $message->author === 'staff' ? ($message->user?->name ?? __('qalam-helpdesk::messages.team')) : $ticket->name }}
                    @if ($message->internal) · {{ __('qalam-helpdesk::messages.internal') }}@endif
                    · {{ qalam_admin_date($message->created_at) }}
                </div>
                <div style="white-space:pre-wrap">{{ $message->body }}</div>
                @if ($message->file_path)<div style="white-space:normal"><a href="{{ route('qalam-helpdesk.file', $message->id) }}" style="text-decoration:underline">📎 {{ $message->file_name }}</a></div>@endif
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
