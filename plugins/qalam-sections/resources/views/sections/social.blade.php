@php
    use QalamSections\Blocks\ButtonsBlock;
    use QalamSections\Blocks\SocialBlock;
    use QalamSections\Section;
    $links = SocialBlock::links($c);
    $align = in_array($c['align'] ?? 'center', ButtonsBlock::ALIGNMENTS, true) ? ($c['align'] ?? 'center') : 'center';
@endphp
@if ($links !== [])
<div {!! Section::wrapper($c, 'social', 'qs-align-'.$align) !!}>
    @if (filled($c['heading'] ?? null))<h2 class="qs-social-title">{{ $c['heading'] }}</h2>@endif
    <ul class="qs-links" role="list">
        @foreach ($links as $link)<li><a href="{{ $link['url'] }}" aria-label="{{ $link['label'] }}" title="{{ $link['label'] }}"@if ($link['external']) target="_blank" rel="noopener noreferrer"@endif>{!! $link['icon'] !!}</a></li>@endforeach
    </ul>
</div>
@endif
