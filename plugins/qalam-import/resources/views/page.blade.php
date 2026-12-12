<x-filament-panels::page>
    <form wire:submit="import" style="display:flex;flex-direction:column;gap:1.5rem">
        {{ $this->form }}
        <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="import">{{ __('qalam-import::messages.start') }}</x-filament::button>
            <span wire:loading wire:target="import" style="opacity:.7">{{ __('qalam-import::messages.working') }}</span>
        </div>
    </form>

    @php($media = $this->mediaStats())
    @if (array_sum($media) > 0)
        <x-filament::section :heading="__('qalam-import::messages.images')">
            <p>{{ __('qalam-import::messages.images_status', $media) }}</p>
            <p style="font-size:.875rem;opacity:.7">{{ __('qalam-import::messages.images_help') }}</p>
            <div style="display:flex;gap:.6rem;margin-top:.75rem">
                @if ($media['pending'] > 0)<x-filament::button size="sm" color="gray" wire:click="processImages">{{ __('qalam-import::messages.process_now') }}</x-filament::button>@endif
                @if ($media['failed'] > 0)<x-filament::button size="sm" color="gray" wire:click="retryImages">{{ __('qalam-import::messages.retry') }}</x-filament::button>@endif
            </div>
        </x-filament::section>
    @endif

    @php($runs = $this->runs())
    @if ($runs !== [])
        <x-filament::section :heading="__('qalam-import::messages.history')">
            <div style="display:grid;gap:.9rem">
                @foreach ($runs as $run)
                    <div style="border-bottom:1px solid rgba(127,127,127,.15);padding-bottom:.7rem">
                        <div style="display:flex;gap:.6rem;align-items:center;flex-wrap:wrap">
                            <x-filament::badge :color="$run['status'] === 'done' ? 'success' : ($run['status'] === 'failed' ? 'danger' : 'warning')">{{ __('qalam-import::messages.status_'.$run['status']) }}</x-filament::badge>
                            <strong>{{ $run['source'] }}</strong>
                            <span style="opacity:.7" dir="ltr">{{ $run['origin'] }}</span>
                            <span style="opacity:.7">{{ $run['date'] }}</span>
                        </div>
                        @if ($run['counts'])
                            <div style="font-size:.875rem;margin-top:.3rem">{{ __('qalam-import::messages.done_detail', array_map('strval', $run['counts'])) }}</div>
                        @endif
                        @if ($run['log'])
                            <pre style="white-space:pre-wrap;font-size:.8rem;opacity:.8;margin-top:.4rem;max-height:10rem;overflow:auto">{{ $run['log'] }}</pre>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
