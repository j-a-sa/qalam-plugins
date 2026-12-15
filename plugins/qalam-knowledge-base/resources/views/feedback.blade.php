<div style="display:grid;gap:.6rem">
    @forelse ($items as $item)
        <div style="padding:.6rem .8rem;border:1px solid rgba(127,127,127,.25);border-radius:.6rem">
            <div style="font-size:.8rem;opacity:.7">{{ $item->helpful ? __('qalam-knowledge-base::messages.yes') : __('qalam-knowledge-base::messages.no') }} · {{ qalam_admin_date($item->created_at) }}</div>
            <div style="white-space:pre-line">{{ $item->comment }}</div>
        </div>
    @empty
        <p style="opacity:.7">{{ __('qalam-knowledge-base::messages.no_comments') }}</p>
    @endforelse
</div>
