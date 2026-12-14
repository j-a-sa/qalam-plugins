<x-filament-panels::page>
    @php($a = $this->record)
    <x-filament::section>
        <dl style="display:grid;grid-template-columns:max-content 1fr;gap:.5rem 1.2rem;margin:0">
            <dt style="opacity:.7">{{ __('qalam-jobs::messages.job') }}</dt><dd style="margin:0">{{ $a->job?->title ?? '—' }}</dd>
            <dt style="opacity:.7">{{ __('qalam-jobs::messages.status') }}</dt><dd style="margin:0">{{ \QalamJobs\Models\Application::statuses()[$a->status] ?? $a->status }}</dd>
            <dt style="opacity:.7">{{ __('qalam-jobs::messages.email') }}</dt><dd style="margin:0" dir="ltr">{{ $a->email }}</dd>
            <dt style="opacity:.7">{{ __('qalam-jobs::messages.phone') }}</dt><dd style="margin:0" dir="ltr">{{ $a->phone ?: '—' }}</dd>
            <dt style="opacity:.7">{{ __('qalam-jobs::messages.link') }}</dt><dd style="margin:0" dir="ltr">@if ($a->link)<a href="{{ $a->link }}" target="_blank" rel="noopener noreferrer nofollow" style="text-decoration:underline">{{ $a->link }}</a>@else — @endif</dd>
            <dt style="opacity:.7">{{ __('qalam-jobs::messages.cv') }}</dt><dd style="margin:0">{{ $a->cv_name ?: '—' }}</dd>
            <dt style="opacity:.7">{{ __('qalam-jobs::messages.applied_at') }}</dt><dd style="margin:0">{{ qalam_admin_date($a->created_at) }}</dd>
        </dl>
    </x-filament::section>
    <x-filament::section :heading="__('qalam-jobs::messages.cover')">
        <div style="white-space:pre-wrap;line-height:1.8">{{ $a->cover ?: '—' }}</div>
    </x-filament::section>
    @if ($a->notes)
        <x-filament::section :heading="__('qalam-jobs::messages.notes')">
            <div style="white-space:pre-wrap;line-height:1.8">{{ $a->notes }}</div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
