@php
    use QalamSections\Blocks\ProgressBlock;
    use QalamSections\Section;
    $items = ProgressBlock::items($c);
@endphp
@if ($items !== [])
<section {!! Section::wrapper($c, 'progress') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <div class="qs-prog">
        @foreach ($items as $item)
            <div class="qs-prog-row">
                <div class="qs-prog-head"><span>{{ $item['label'] }}</span><b aria-hidden="true">{{ $item['text'] }}</b></div>
                <div class="qs-prog-bar" role="progressbar" aria-label="{{ $item['label'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $item['percent'] }}" aria-valuetext="{{ $item['text'] }}"><span style="--qs-p:{{ $item['percent'] }}%"></span></div>
            </div>
        @endforeach
    </div>
</section>
@endif
