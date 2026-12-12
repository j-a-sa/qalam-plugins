@php
    use QalamSections\Blocks\LatestPostsBlock;
    use QalamSections\Section;
    $items = (array) ($c['_items'] ?? []);
    $list = ($c['layout'] ?? 'grid') === 'list';
    $cols = (int) ($c['columns'] ?? 3);
    $cols = in_array($cols, [2, 3, 4], true) ? $cols : 3;
    $showImage = LatestPostsBlock::shows($c, 'image');
    $showDate = LatestPostsBlock::shows($c, 'date');
    $showExcerpt = LatestPostsBlock::shows($c, 'excerpt');
    $media = $showImage && collect($items)->contains(fn ($item) => filled($item['image'] ?? null));
    $url = Section::url($c['button_url'] ?? null);
@endphp
<section {!! Section::wrapper($c, 'latest-posts') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    @if ($items === [] && filled($c['_hint'] ?? null))
        <p class="qs-icards-hint">{{ $c['_hint'] }}</p>
    @endif
    @if ($items !== [])
        <ul class="qs-icards {{ $list ? 'qs-posts-list' : 'qs-icards-'.$cols }}" role="list">
            @foreach ($items as $item)
                <li>
                    <article class="qs-icard qs-icard-linked">
                        @if ($media)
                            <div class="qs-icard-media">
                                @if (filled($item['image'] ?? null))<img src="{{ $item['image'] }}" alt="" loading="lazy" decoding="async"@if (! empty($item['width']) && ! empty($item['height'])) width="{{ (int) $item['width'] }}" height="{{ (int) $item['height'] }}"@endif>@endif
                            </div>
                        @endif
                        <div class="qs-icard-body">
                            @if ($showDate && filled($item['date'] ?? null))<time class="qs-post-date" datetime="{{ $item['datetime'] }}">{{ $item['date'] }}</time>@endif
                            <h3 class="qs-icard-title"><a class="qs-icard-link" href="{{ $item['url'] }}">{{ $item['title'] }}</a></h3>
                            @if ($showExcerpt && filled($item['excerpt'] ?? null))<p>{{ $item['excerpt'] }}</p>@endif
                        </div>
                    </article>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($items !== [] && $url && filled($c['button_label'] ?? null))<div class="qs-actions qs-posts-more"><a class="qs-btn qs-btn-ghost" href="{{ $url }}">{{ $c['button_label'] }}</a></div>@endif
</section>
