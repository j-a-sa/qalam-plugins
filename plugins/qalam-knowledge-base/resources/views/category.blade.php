<div class="qkb">
    @include('qalam-knowledge-base::styles')
    <ol class="qkb-crumbs"><li><a href="{{ \QalamKnowledgeBase\KnowledgeBase::home($locale) }}">{{ \QalamKnowledgeBase\KnowledgeBase::title($locale) }}</a></li><li aria-current="page">{{ $category->name }}</li></ol>
    <h1>{{ $category->name }}</h1>
    @if (filled($category->description))<p class="qkb-intro">{{ $category->description }}</p>@endif
    @include('qalam-knowledge-base::list')
    @include('qalam-knowledge-base::support')
</div>
