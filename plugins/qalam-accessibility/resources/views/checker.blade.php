<x-filament-panels::page>
    @php($results = $this->results())
    <x-filament::section>
        <p style="margin:0;line-height:1.8">{{ __('qalam-accessibility::messages.checker_intro', ['count' => \QalamAccessibility\Checker::LIMIT]) }}</p>
    </x-filament::section>
    @if ($results === [])
        <x-filament::section>
            <p style="margin:0">✓ {{ __('qalam-accessibility::messages.all_good') }}</p>
        </x-filament::section>
    @else
        <p style="margin:0;font-weight:600">{{ trans_choice('qalam-accessibility::messages.found', count($results), ['count' => count($results)]) }}</p>
        @foreach ($results as $row)
            <x-filament::section :heading="$row['post']->title" :description="__('qalam-accessibility::messages.type_'.$row['post']->type)" collapsible>
                <x-slot name="afterHeader">
                    <x-filament::link :href="$this->editUrl($row['post'])" icon="heroicon-o-pencil-square">{{ __('qalam-accessibility::messages.edit') }}</x-filament::link>
                </x-slot>
                <ul style="margin:0;padding-inline-start:1.2rem;display:grid;gap:.4rem;line-height:1.7">
                    @foreach ($row['issues'] as $issue)
                        <li><strong>{{ __('qalam-accessibility::messages.issue_'.$issue['type']) }}</strong>@if ($issue['detail'] !== '') <span style="opacity:.7" dir="auto">({{ $issue['detail'] }})</span>@endif<br><span style="opacity:.8;font-size:.9em">{{ __('qalam-accessibility::messages.fix_'.$issue['type']) }}</span></li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endforeach
    @endif
</x-filament-panels::page>
