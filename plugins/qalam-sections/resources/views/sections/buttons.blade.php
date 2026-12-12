@php
    use QalamSections\Blocks\ButtonsBlock;
    use QalamSections\Section;
    $align = in_array($c['align'] ?? 'center', ButtonsBlock::ALIGNMENTS, true) ? ($c['align'] ?? 'center') : 'center';
    $buttons = ButtonsBlock::items($c);
@endphp
@if ($buttons !== [])
<div {!! Section::wrapper($c, 'buttons', 'qs-align-'.$align) !!}>
    <div class="qs-actions">
        @foreach ($buttons as $button)<a class="qs-btn{{ $button['outline'] ? ' qs-btn-ghost' : '' }}" href="{{ $button['url'] }}"@if ($button['new_tab']) target="_blank" rel="noopener noreferrer"@endif>{{ $button['label'] }}</a>@endforeach
    </div>
</div>
@endif
