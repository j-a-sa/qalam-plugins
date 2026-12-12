@php
    use QalamSections\Blocks\HeadingBlock;
    use QalamSections\Section;
    $tag = HeadingBlock::level($c);
    $align = HeadingBlock::align($c);
@endphp
@if (filled($c['heading'] ?? null))
<div {!! Section::wrapper($c, 'heading', 'qs-heading-'.$align) !!}>
    @if (filled($c['eyebrow'] ?? null))<span class="qs-eyebrow">{{ $c['eyebrow'] }}</span>@endif
    <{{ $tag }} class="qs-heading-title">{{ $c['heading'] }}</{{ $tag }}>
    @if (filled($c['text'] ?? null))<p class="qs-heading-text">{!! Section::text($c['text']) !!}</p>@endif
    @if (! empty($c['divider']))<span class="qs-heading-line" aria-hidden="true"></span>@endif
</div>
@endif
