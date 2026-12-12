@php
    use QalamSections\Section;
    $image = Section::image($c['image'] ?? null);
    $url = Section::url($c['button_url'] ?? null);
    $bullets = Section::lines($c['bullets'] ?? '');
@endphp
<section {!! Section::wrapper($c, 'split', ($c['image_side'] ?? 'start') === 'end' ? 'qs-split-end' : '') !!}>
    @if ($image)<div class="qs-split-media"><img src="{{ $image }}" alt="{{ $c['heading'] ?? '' }}" loading="lazy" decoding="async"></div>@endif
    <div>
        @if (filled($c['eyebrow'] ?? null))<span class="qs-eyebrow">{{ $c['eyebrow'] }}</span>@endif
        <h2>{{ $c['heading'] ?? '' }}</h2>
        @if (filled($c['text'] ?? null))<p>{!! Section::text($c['text']) !!}</p>@endif
        @if ($bullets)<ul>@foreach ($bullets as $line)<li>{{ $line }}</li>@endforeach</ul>@endif
        @if ($url && filled($c['button_label'] ?? null))<div class="qs-actions"><a class="qs-btn" href="{{ $url }}">{{ $c['button_label'] }}</a></div>@endif
    </div>
</section>
