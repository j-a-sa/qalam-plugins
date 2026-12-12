@php
    use QalamSections\Blocks\ComparisonBlock;
    use QalamSections\Icons;
    use QalamSections\Section;
    $table = ComparisonBlock::table($c);
    $label = trim((string) ($c['feature_label'] ?? ''));
    $caption = filled($c['heading'] ?? null) ? $c['heading'] : Section::label('comparison_caption');
@endphp
@if ($table !== null)
<section {!! Section::wrapper($c, 'comparison') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <div class="qs-cmp-scroll" role="region" aria-label="{{ $caption }}" tabindex="0">
        <table class="qs-cmp">
            <thead>
                <tr>
                    @if ($label !== '')<th scope="col">{{ $label }}</th>@else<td></td>@endif
                    @foreach ($table['columns'] as $i => $column)<th scope="col"@if ($table['highlight'] === $i) class="qs-cmp-hl"@endif>{{ $column }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($table['rows'] as $row)
                    <tr>
                        <th scope="row">{{ $row['label'] }}</th>
                        @foreach ($row['cells'] as $i => $cell)
                            <td @if ($table['highlight'] === $i) class="qs-cmp-hl"@endif>@if ($cell['type'] === 'yes')<span class="qs-cmp-yes" role="img" aria-label="{{ Section::label('comparison_yes') }}">{!! Icons::svg('check') !!}</span>@elseif ($cell['type'] === 'no')<span class="qs-cmp-no" role="img" aria-label="{{ Section::label('comparison_no') }}">{!! Icons::svg('x') !!}</span>@elseif ($cell['type'] === 'text'){{ $cell['text'] }}@else<span aria-hidden="true">—</span>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif
