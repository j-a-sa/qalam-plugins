<ul class="qkb-list">
    @foreach ($articles as $item)
        <li><a href="{{ \QalamKnowledgeBase\KnowledgeBase::url($item, $locale) }}"><b>{{ $item->title }}</b>@if (filled($item->summary))<span>{{ $item->summary }}</span>@endif</a></li>
    @endforeach
</ul>
