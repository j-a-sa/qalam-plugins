<x-filament-panels::page>
    @php($tally = $this->tally())
    @php($texts = $this->texts())
    @php($average = $this->quizAverage())
    <x-filament::section>
        <div style="display:flex;gap:1.5rem;flex-wrap:wrap;font-size:.95rem">
            <span><strong>{{ number_format($tally['people']) }}</strong> {{ __('qalam-polls::messages.responses') }}</span>
            <span>{{ __('qalam-polls::messages.kind_'.$this->poll()->kind) }}</span>
            @if ($average !== null)<span>{{ __('qalam-polls::messages.average_score', ['score' => $average, 'total' => count($this->poll()->graded())]) }}</span>@endif
            <span>{{ $this->poll()->isOpen() ? __('qalam-polls::messages.status_open') : __('qalam-polls::messages.status_closed') }}</span>
        </div>
    </x-filament::section>
    @foreach ($tally['questions'] as $question)
        <x-filament::section :heading="$question['label']">
            @if (isset($question['options']))
                @foreach ($question['options'] as $option)
                    <div style="margin-bottom:.7rem">
                        <div style="display:flex;justify-content:space-between;gap:1rem;font-size:.9rem"><span>{{ $option['label'] }}</span><span style="opacity:.75">{{ $option['percent'] }}% · {{ trans_choice('qalam-polls::messages.votes', $option['votes'], ['count' => number_format($option['votes'])]) }}</span></div>
                        <div style="height:.5rem;border-radius:1rem;background:rgba(127,127,127,.18);overflow:hidden;margin-top:.25rem"><div style="height:100%;width:{{ $option['percent'] }}%;background:rgb(var(--primary-600, 15 61 62))"></div></div>
                    </div>
                @endforeach
            @elseif ($question['type'] === 'rating')
                <p style="margin:0 0 .5rem">{{ $question['average'] === null ? '—' : __('qalam-polls::messages.average_js', ['average' => $question['average']]) }}</p>
                <div style="display:flex;gap:1rem;flex-wrap:wrap;font-size:.9rem;opacity:.8">
                    @foreach ($question['ratings'] as $stars => $count)<span dir="ltr">{{ str_repeat('★', $stars) }} {{ $count }}</span>@endforeach
                </div>
            @else
                @forelse ($texts[$question['id']] ?? [] as $text)
                    <div style="padding:.55rem .8rem;border-radius:.6rem;background:rgba(127,127,127,.1);margin-bottom:.45rem;white-space:pre-wrap">{{ $text['text'] }}<div style="font-size:.75rem;opacity:.6;margin-top:.2rem">{{ $text['at'] }}</div></div>
                @empty
                    <p style="opacity:.7;margin:0">—</p>
                @endforelse
            @endif
            <p style="font-size:.8rem;opacity:.6;margin:.4rem 0 0">{{ __('qalam-polls::messages.answered_count', ['count' => number_format($question['answered'])]) }}</p>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
