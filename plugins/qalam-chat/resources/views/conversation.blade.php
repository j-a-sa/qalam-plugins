<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex;gap:1rem;flex-wrap:wrap;font-size:.9rem;opacity:.8">
            @if ($record->name)<span>{{ $record->name }}</span>@endif
            @if ($record->contact)<span dir="ltr">{{ $record->contact }}</span>@endif
            @if ($record->page)<span dir="ltr">{{ rawurldecode($record->page) }}</span>@endif
            <span>{{ \QalamChat\Models\Conversation::statuses()[$record->status] ?? $record->status }}</span>
        </div>
    </x-filament::section>
    <div style="display:flex;flex-direction:column;gap:.6rem;max-width:760px">
        @foreach ($this->messages() as $message)
            @php($mine = in_array($message['role'], ['bot', 'staff'], true))
            <div style="align-self:{{ $message['role'] === 'system' ? 'center' : ($mine ? 'flex-start' : 'flex-end') }};max-width:85%;padding:.6rem .9rem;border-radius:.8rem;white-space:pre-wrap;line-height:1.7;{{ $message['role'] === 'visitor' ? 'background:#0f3d3e;color:#fff' : ($message['role'] === 'staff' ? 'background:#ecfdf3' : ($message['role'] === 'system' ? 'font-size:.8rem;opacity:.7' : 'background:rgba(127,127,127,.12)')) }}">
                <div style="font-size:.72rem;opacity:.7;margin-bottom:.2rem">{{ __('qalam-chat::messages.role_'.$message['role']) }} · {{ $message['time'] }}</div>{{ $message['body'] }}
                @foreach ($message['sources'] as $source)<div style="font-size:.8rem"><a href="{{ $source['url'] }}" target="_blank" style="text-decoration:underline">↗ {{ $source['title'] }}</a></div>@endforeach
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
