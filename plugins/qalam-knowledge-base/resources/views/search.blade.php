<div class="qkb">
    @include('qalam-knowledge-base::styles')
    <ol class="qkb-crumbs"><li><a href="{{ \QalamKnowledgeBase\KnowledgeBase::home($locale) }}">{{ \QalamKnowledgeBase\KnowledgeBase::title($locale) }}</a></li><li aria-current="page">{{ __('qalam-knowledge-base::messages.search') }}</li></ol>
    <h1>{{ $title }}</h1>
    @include('qalam-knowledge-base::search-form')
    @if ($query !== '')
        @if ($results->isEmpty())
            <p class="qkb-empty" role="status">{{ __('qalam-knowledge-base::messages.no_results') }}</p>
        @else
            <p class="qkb-meta" role="status">{{ trans_choice('qalam-knowledge-base::messages.article_count', $results->count(), ['count' => $results->count()]) }}</p>
            @include('qalam-knowledge-base::list', ['articles' => $results])
        @endif
    @endif
    @include('qalam-knowledge-base::support')
</div>
