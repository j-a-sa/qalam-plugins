@php
    use QalamSections\Blocks\NoticeBlock;
    use QalamSections\Icons;
    use QalamSections\Section;
    $type = NoticeBlock::type($c);
    $body = Section::paragraphs($c['text'] ?? '');
@endphp
@if ($body !== '')
<div {!! Section::wrapper($c, 'notice') !!}>
    <div class="qs-notice-box qs-notice-{{ $type }}" role="note" aria-label="{{ Section::label('notice_'.$type) }}">
        @if (NoticeBlock::hasIcon($c))<span class="qs-notice-icon">{!! Icons::svg(NoticeBlock::TYPES[$type]) !!}</span>@endif
        <div class="qs-notice-body">
            @if (filled($c['title'] ?? null))<p class="qs-notice-title">{{ $c['title'] }}</p>@endif
            {!! $body !!}
        </div>
        @if (! empty($c['dismissible']))<button type="button" class="qs-notice-close" data-qs-dismiss aria-label="{{ Section::label('notice_close') }}" hidden><span aria-hidden="true">&times;</span></button>@endif
    </div>
</div>
@endif
