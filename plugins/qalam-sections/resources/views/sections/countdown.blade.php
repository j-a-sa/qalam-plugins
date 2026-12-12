@php
    use QalamSections\Blocks\CountdownBlock;
    use QalamSections\Section;
    $url = Section::url($c['button_url'] ?? null);
    $done = trim((string) ($c['expired_text'] ?? ''));
    $expired = $c['_left'] === 0;
@endphp
<section {!! Section::wrapper($c, 'countdown') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['text'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['text'] ?? null))<p>{!! Section::text($c['text']) !!}</p>@endif
        </div>
    @endif
    @unless ($expired)
        <div class="qs-countdown-units" role="timer" data-qs-countdown="{{ $c['_target'] }}" data-qs-expire="{{ $c['_hide'] ? 'hide' : 'message' }}"@if ($c['_arabic']) data-qs-arabic @endif>
            @foreach (CountdownBlock::UNITS as $unit => $key)<div class="qs-countdown-unit"><b data-unit="{{ $unit }}">{{ CountdownBlock::digits($c['_parts'][$unit], $c['_arabic']) }}</b><span>{{ __('qalam-sections::messages.countdown_'.$key) }}</span></div>@endforeach
        </div>
    @endunless
    @if (! $c['_hide'] && $done !== '')<p class="qs-countdown-done"@unless ($expired) hidden @endunless>{!! Section::text($done) !!}</p>@endif
    @if ($url && filled($c['button_label'] ?? null))<div class="qs-actions"><a class="qs-btn" href="{{ $url }}">{{ $c['button_label'] }}</a></div>@endif
</section>
